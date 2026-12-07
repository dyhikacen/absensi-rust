import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:uuid/uuid.dart';

import '../core/app_theme.dart';
import '../models/offline_scan_item.dart';
import '../models/scan_result.dart';
import '../services/api_service.dart';
import '../services/local_db_service.dart';
import '../utils/time_helper.dart';
import 'login_screen.dart';

class ScannerScreen extends StatefulWidget {
  const ScannerScreen({
    super.key,
    this.apiService,
  });

  final ApiService? apiService;

  @override
  State<ScannerScreen> createState() => _ScannerScreenState();
}

class _ScannerScreenState extends State<ScannerScreen> {
  static const Duration _qrCooldown = Duration(milliseconds: 2500);
  static const Uuid _uuid = Uuid();

  late final MobileScannerController _scannerController;
  late final ApiService _apiService;

  final Map<String, DateTime> _lastScannedAt = <String, DateTime>{};
  bool _isProcessing = false;
  bool _isOfflineMode = false;
  int _pendingQueueCount = 0;
  ScanResult? _lastResult;

  @override
  void initState() {
    super.initState();
    _apiService = widget.apiService ?? ApiService.instance;
    _scannerController = MobileScannerController(
      detectionSpeed: DetectionSpeed.normal,
      formats: const [BarcodeFormat.qrCode],
    );
    _loadPendingCount();
  }

  Future<void> _loadPendingCount() async {
    final count = await LocalDbService.instance.countPendingScans();
    if (!mounted) {
      return;
    }
    setState(() {
      _pendingQueueCount = count;
    });
  }

  @override
  void dispose() {
    _scannerController.dispose();
    super.dispose();
  }

  Future<void> _onDetect(BarcodeCapture capture) async {
    if (_isProcessing) {
      return;
    }

    String? qrToken;
    for (final barcode in capture.barcodes) {
      final raw = barcode.rawValue?.trim();
      if (raw != null && raw.isNotEmpty) {
        qrToken = raw;
        break;
      }
    }

    if (qrToken == null) {
      return;
    }

    final now = DateTime.now();
    final previous = _lastScannedAt[qrToken];
    if (previous != null && now.difference(previous) < _qrCooldown) {
      return;
    }

    _lastScannedAt[qrToken] = now;
    setState(() {
      _isProcessing = true;
    });
    await HapticFeedback.heavyImpact();

    try {
      final clientScanUuid = _uuid.v4();
      final result = await _processOnlineWithOfflineFallback(
        qrToken: qrToken,
        clientScanUuid: clientScanUuid,
        scannedAt: now,
      );

      if (!mounted) {
        return;
      }
      setState(() {
        _lastResult = result;
      });
    } on AuthExpiredException {
      await _apiService.logout();
      if (!mounted) {
        return;
      }
      Navigator.of(context).pushAndRemoveUntil(
        MaterialPageRoute<void>(
          builder: (_) => const LoginScreen(
            initialNotice: 'Sesi JWT berakhir. Silakan login kembali.',
          ),
        ),
        (_) => false,
      );
    } finally {
      if (mounted) {
        setState(() {
          _isProcessing = false;
        });
      } else {
        _isProcessing = false;
      }
    }
  }

  Future<ScanResult> _processOnlineWithOfflineFallback({
    required String qrToken,
    required String clientScanUuid,
    required DateTime scannedAt,
  }) async {
    try {
      final onlineResult = await _apiService.sendSingleScan(
        qrToken: qrToken,
        clientScanUuid: clientScanUuid,
        scannedAt: scannedAt,
      );
      if (mounted && _isOfflineMode) {
        setState(() {
          _isOfflineMode = false;
        });
      }
      return onlineResult;
    } on OfflineFallbackException {
      return _handleOfflineScan(
        qrToken: qrToken,
        clientScanUuid: clientScanUuid,
        scannedAt: scannedAt,
      );
    }
  }

  Future<ScanResult> _handleOfflineScan({
    required String qrToken,
    required String clientScanUuid,
    required DateTime scannedAt,
  }) async {
    final db = LocalDbService.instance;
    final student = await db.findStudentByQrToken(qrToken);
    final checkInTime = TimeHelper.formatTime(scannedAt);
    final attendanceDate = TimeHelper.formatDate(scannedAt);

    if (student == null) {
      return ScanResult(
        tone: ScanVisualTone.deniedRed,
        badgeLabel: 'QR TIDAK DIKENALI (OFFLINE)',
        reasonCode: 'DENIED_INVALID_QR',
        message: 'Kartu QR tidak ditemukan di cache lokal. Unduh ulang data siswa saat online.',
        isOffline: true,
        checkInTime: checkInTime,
      );
    }

    if (student.isSuspended) {
      final reason = (student.suspensionReason?.trim().isNotEmpty ?? false)
          ? student.suspensionReason!
          : 'Tidak ada keterangan skorsing.';
      return ScanResult(
        tone: ScanVisualTone.deniedRed,
        badgeLabel: 'DITOLAK — SKORSING (OFFLINE)',
        reasonCode: 'DENIED_SUSPENDED',
        message: 'Ditolak masuk: $reason',
        isOffline: true,
        studentName: student.fullName,
        studentNis: student.nis,
        className: student.className,
        studentType: student.studentType,
        checkInTime: checkInTime,
      );
    }

    final alreadyQueuedToday = await db.hasLocalScanForTokenOnDate(
      qrToken,
      attendanceDate,
    );

    if (alreadyQueuedToday) {
      return ScanResult(
        tone: ScanVisualTone.warningAmber,
        badgeLabel: 'SUDAH DI ANTREAN HARI INI',
        reasonCode: 'DENIED_ALREADY_RECORDED',
        message: 'Siswa sudah dipindai dan tersimpan di antrean offline hari ini.',
        isOffline: true,
        studentName: student.fullName,
        studentNis: student.nis,
        className: student.className,
        studentType: student.studentType,
        checkInTime: checkInTime,
      );
    }

    final schedule = await db.getSchoolSchedule();
    final isLate = TimeHelper.isLate(scannedAt, schedule.lateThresholdTime);
    final localStatus = isLate ? 'telat' : 'hadir';

    await db.enqueueOfflineScan(
      OfflineScanItem(
        clientScanUuid: clientScanUuid,
        qrToken: qrToken,
        scannedAt: TimeHelper.formatIso8601WithOffset(scannedAt),
        attendanceDate: attendanceDate,
        localStatus: localStatus,
        studentName: student.fullName,
        studentNis: student.nis,
        className: student.className,
        createdAt: TimeHelper.formatIso8601WithOffset(DateTime.now()),
      ),
    );

    final newPendingCount = await db.countPendingScans();
    if (mounted) {
      setState(() {
        _isOfflineMode = true;
        _pendingQueueCount = newPendingCount;
      });
    }

    return ScanResult(
      tone: isLate ? ScanVisualTone.warningAmber : ScanVisualTone.allowedGreen,
      badgeLabel: isLate
          ? 'TERLAMBAT — TERSIMPAN OFFLINE'
          : 'HADIR — TERSIMPAN OFFLINE',
      reasonCode: isLate ? 'OFFLINE_LATE' : 'OFFLINE_ON_TIME',
      message: 'TERSIMPAN OFFLINE (Menunggu Sinyal) • Antrean: $newPendingCount',
      isOffline: true,
      studentName: student.fullName,
      studentNis: student.nis,
      className: student.className,
      studentType: student.studentType,
      checkInTime: checkInTime,
    );
  }

  Color _cardColorForTone(ScanVisualTone tone) {
    return switch (tone) {
      ScanVisualTone.allowedGreen => AppTheme.scanGreen,
      ScanVisualTone.warningAmber => AppTheme.scanAmber,
      ScanVisualTone.deniedRed => AppTheme.scanRed,
    };
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppTheme.backgroundWhite,
      appBar: AppBar(
        title: const Text('Pemindai Kartu QR'),
        actions: [
          ValueListenableBuilder<MobileScannerState>(
            valueListenable: _scannerController,
            builder: (context, state, _) {
              final torchOn = state.torchState == TorchState.on;
              return Padding(
                padding: const EdgeInsets.only(right: 8),
                child: SizedBox(
                  height: 48,
                  width: 48,
                  child: IconButton(
                    tooltip: 'Lampu Kilat',
                    onPressed: () => _scannerController.toggleTorch(),
                    icon: Icon(
                      torchOn ? Icons.flash_on : Icons.flash_off,
                      color: AppTheme.inkPrimary,
                    ),
                  ),
                ),
              );
            },
          ),
        ],
      ),
      body: SafeArea(
        child: Column(
          children: [
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
              decoration: BoxDecoration(
                color: _isOfflineMode ? AppTheme.scanAmber : AppTheme.cardSlate,
                border: const Border(
                  bottom: BorderSide(color: AppTheme.borderSlate, width: 1),
                ),
              ),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    _isProcessing
                        ? 'MEMPROSES SCAN...'
                        : (_isOfflineMode
                            ? 'MODE OFFLINE (FALLBACK)'
                            : 'MODE ONLINE-FIRST'),
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                      color: _isOfflineMode
                          ? AppTheme.backgroundWhite
                          : AppTheme.inkPrimary,
                    ),
                  ),
                  Text(
                    'Antrean Offline: $_pendingQueueCount',
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w600,
                      color: _isOfflineMode
                          ? AppTheme.backgroundWhite
                          : AppTheme.slateSecondary,
                    ),
                  ),
                ],
              ),
            ),
            Expanded(
              flex: 5,
              child: Stack(
                fit: StackFit.expand,
                children: [
                  MobileScanner(
                    controller: _scannerController,
                    onDetect: _onDetect,
                    errorBuilder: (context, error) {
                      return Container(
                        color: AppTheme.inkPrimary,
                        padding: const EdgeInsets.all(24),
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            const Icon(
                              Icons.videocam_off_outlined,
                              color: AppTheme.backgroundWhite,
                              size: 40,
                            ),
                            const SizedBox(height: 12),
                            const Text(
                              'Kamera tidak dapat diakses. Pastikan izin kamera telah diberikan di pengaturan Android.',
                              textAlign: TextAlign.center,
                              style: TextStyle(
                                color: AppTheme.backgroundWhite,
                                fontSize: 14,
                              ),
                            ),
                            const SizedBox(height: 16),
                            SizedBox(
                              width: 180,
                              child: ElevatedButton(
                                style: ElevatedButton.styleFrom(
                                  backgroundColor: AppTheme.backgroundWhite,
                                  foregroundColor: AppTheme.inkPrimary,
                                ),
                                onPressed: () => _scannerController.start(),
                                child: const Text('Coba Lagi'),
                              ),
                            ),
                          ],
                        ),
                      );
                    },
                  ),
                  IgnorePointer(
                    child: Center(
                      child: Container(
                        width: 230,
                        height: 230,
                        decoration: BoxDecoration(
                          border: Border.all(
                            color: AppTheme.backgroundWhite,
                            width: 2,
                          ),
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
            Expanded(
              flex: 4,
              child: Container(
                width: double.infinity,
                padding: const EdgeInsets.all(16),
                decoration: const BoxDecoration(
                  color: AppTheme.backgroundWhite,
                  border: Border(
                    top: BorderSide(color: AppTheme.borderSlate, width: 1),
                  ),
                ),
                child: _lastResult == null
                    ? Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(20),
                        decoration: BoxDecoration(
                          color: AppTheme.cardSlate,
                          border: Border.all(color: AppTheme.borderSlate, width: 1),
                          borderRadius: BorderRadius.circular(4),
                        ),
                        child: const Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Icon(
                              Icons.qr_code_2,
                              size: 36,
                              color: AppTheme.slateSecondary,
                            ),
                            SizedBox(height: 10),
                            Text(
                              'Arahkan kamera ke kartu QR pelajar',
                              textAlign: TextAlign.center,
                              style: TextStyle(
                                fontSize: 16,
                                fontWeight: FontWeight.w700,
                                color: AppTheme.inkPrimary,
                              ),
                            ),
                            SizedBox(height: 4),
                            Text(
                              'Cooldown otomatis 2.5 detik per kartu yang sama.',
                              textAlign: TextAlign.center,
                              style: TextStyle(
                                fontSize: 13,
                                color: AppTheme.slateSecondary,
                              ),
                            ),
                          ],
                        ),
                      )
                    : Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(18),
                        decoration: BoxDecoration(
                          color: _cardColorForTone(_lastResult!.tone),
                          borderRadius: BorderRadius.circular(4),
                        ),
                        child: SingleChildScrollView(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  Flexible(
                                    child: Container(
                                      padding: const EdgeInsets.symmetric(
                                        horizontal: 10,
                                        vertical: 5,
                                      ),
                                      color: AppTheme.backgroundWhite,
                                      child: Text(
                                        _lastResult!.badgeLabel,
                                        style: TextStyle(
                                          fontSize: 12,
                                          fontWeight: FontWeight.w800,
                                          color: _cardColorForTone(_lastResult!.tone),
                                        ),
                                      ),
                                    ),
                                  ),
                                  if (_lastResult!.checkInTime != null)
                                    Text(
                                      _lastResult!.checkInTime!,
                                      style: const TextStyle(
                                        fontSize: 14,
                                        fontWeight: FontWeight.w700,
                                        color: AppTheme.backgroundWhite,
                                      ),
                                    ),
                                ],
                              ),
                              const SizedBox(height: 12),
                              if (_lastResult!.studentName != null) ...[
                                Text(
                                  _lastResult!.studentName!,
                                  style: const TextStyle(
                                    fontSize: 22,
                                    fontWeight: FontWeight.w800,
                                    color: AppTheme.backgroundWhite,
                                  ),
                                ),
                                const SizedBox(height: 4),
                                Text(
                                  'NIS: ${_lastResult!.studentNis ?? '-'} • Kelas: ${_lastResult!.className ?? '-'} • ${(_lastResult!.studentType ?? '').toUpperCase()}',
                                  style: const TextStyle(
                                    fontSize: 13,
                                    fontWeight: FontWeight.w600,
                                    color: AppTheme.backgroundWhite,
                                  ),
                                ),
                                const SizedBox(height: 10),
                              ],
                              Text(
                                _lastResult!.message,
                                style: const TextStyle(
                                  fontSize: 14,
                                  fontWeight: FontWeight.w500,
                                  color: AppTheme.backgroundWhite,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
