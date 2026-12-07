import 'package:material_ui/material_ui.dart';

import '../core/app_theme.dart';
import '../models/scan_result.dart';
import '../models/school_schedule.dart';
import '../models/server_config.dart';
import '../services/api_service.dart';
import '../services/local_db_service.dart';
import 'login_screen.dart';
import 'scanner_screen.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({
    super.key,
    this.initialNotice,
    this.apiService,
  });

  final String? initialNotice;
  final ApiService? apiService;

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  late final ApiService _apiService;

  String _userName = 'Petugas Piket';
  String _userEmail = '';
  int _cachedStudentsCount = 0;
  int _pendingQueueCount = 0;
  String? _lastSyncAt;
  SchoolSchedule _schedule = SchoolSchedule.defaults();
  ServerConfig _serverConfig = ServerConfig.defaults();

  bool _isSyncingCache = false;
  bool _isSyncingBatch = false;
  String? _bannerMessage;
  bool _bannerIsError = false;

  @override
  void initState() {
    super.initState();
    _apiService = widget.apiService ?? ApiService.instance;
    if (widget.initialNotice != null) {
      _bannerMessage = widget.initialNotice;
      _bannerIsError = true;
    }
    _refreshLocalStats();
  }

  Future<void> _refreshLocalStats() async {
    final db = LocalDbService.instance;
    final profile = await db.getUserProfile();
    final cachedCount = await db.countCachedStudents();
    final pendingCount = await db.countPendingScans();
    final lastSync = await db.getLastCacheSyncAt();
    final schedule = await db.getSchoolSchedule();
    final serverConfig = await db.getServerConfig();

    if (!mounted) {
      return;
    }

    setState(() {
      _userName = profile['name'] ?? 'Petugas Piket';
      _userEmail = profile['email'] ?? '';
      _cachedStudentsCount = cachedCount;
      _pendingQueueCount = pendingCount;
      _lastSyncAt = lastSync;
      _schedule = schedule;
      _serverConfig = serverConfig;
    });
  }

  Future<void> _handleAuthExpired() async {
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
  }

  Future<void> _downloadLatestStudents() async {
    setState(() {
      _isSyncingCache = true;
      _bannerMessage = null;
    });

    try {
      final total = await _apiService.syncOfflineCache();
      await _refreshLocalStats();
      if (!mounted) {
        return;
      }
      setState(() {
        _bannerMessage =
            'Data siswa terbaru berhasil diunduh ($total siswa aktif siap mode offline).';
        _bannerIsError = false;
      });
    } on AuthExpiredException {
      await _handleAuthExpired();
    } on ApiException catch (e) {
      if (!mounted) {
        return;
      }
      setState(() {
        _bannerMessage = e.message;
        _bannerIsError = true;
      });
    } finally {
      if (mounted) {
        setState(() {
          _isSyncingCache = false;
        });
      }
    }
  }

  Future<void> _sendOfflineQueue() async {
    if (_pendingQueueCount == 0) {
      setState(() {
        _bannerMessage = 'Tidak ada antrean offline yang menunggu dikirim.';
        _bannerIsError = false;
      });
      return;
    }

    setState(() {
      _isSyncingBatch = true;
      _bannerMessage = null;
    });

    try {
      final summary = await _apiService.syncOfflineBatch();
      await _refreshLocalStats();
      if (!mounted) {
        return;
      }

      setState(() {
        _bannerMessage =
            'Sinkronisasi selesai: ${summary.inserted} masuk, ${summary.skippedDuplicates} duplikat dilewati, ${summary.errors.length} ditolak.';
        _bannerIsError = summary.errors.isNotEmpty;
      });

      if (summary.errors.isNotEmpty) {
        await _showBatchErrorsDialog(summary);
      }
    } on AuthExpiredException {
      await _handleAuthExpired();
    } on ApiException catch (e) {
      if (!mounted) {
        return;
      }
      setState(() {
        _bannerMessage = e.message;
        _bannerIsError = true;
      });
    } finally {
      if (mounted) {
        setState(() {
          _isSyncingBatch = false;
        });
      }
    }
  }

  Future<void> _showBatchErrorsDialog(BatchSyncSummary summary) async {
    await showDialog<void>(
      context: context,
      builder: (ctx) {
        return AlertDialog(
          backgroundColor: AppTheme.backgroundWhite,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(4),
            side: const BorderSide(color: AppTheme.borderSlate, width: 1),
          ),
          title: const Text(
            'Laporan Item Ditolak Saat Sync',
            style: TextStyle(
              fontSize: 16,
              fontWeight: FontWeight.w700,
              color: AppTheme.inkPrimary,
            ),
          ),
          content: SizedBox(
            width: double.maxFinite,
            child: ListView.separated(
              shrinkWrap: true,
              itemCount: summary.errors.length,
              separatorBuilder: (_, _) => const Divider(color: AppTheme.borderLight),
              itemBuilder: (_, index) {
                final err = summary.errors[index];
                return Padding(
                  padding: const EdgeInsets.symmetric(vertical: 4),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        '${err.reasonCode} • ${err.qrToken}',
                        style: const TextStyle(
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                          color: AppTheme.scanRed,
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        err.message,
                        style: const TextStyle(
                          fontSize: 13,
                          color: AppTheme.inkPrimary,
                        ),
                      ),
                    ],
                  ),
                );
              },
            ),
          ),
          actions: [
            SizedBox(
              height: 48,
              child: ElevatedButton(
                onPressed: () => Navigator.of(ctx).pop(),
                child: const Text('Tutup'),
              ),
            ),
          ],
        );
      },
    );
  }

  Future<void> _openScanner() async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute<void>(
        builder: (_) => ScannerScreen(apiService: _apiService),
      ),
    );
    await _refreshLocalStats();
  }

  Future<void> _logout() async {
    await _apiService.logout();
    if (!mounted) {
      return;
    }
    Navigator.of(context).pushAndRemoveUntil(
      MaterialPageRoute<void>(builder: (_) => const LoginScreen()),
      (_) => false,
    );
  }

  @override
  Widget build(BuildContext context) {
    final busy = _isSyncingCache || _isSyncingBatch;

    return Scaffold(
      backgroundColor: AppTheme.backgroundWhite,
      appBar: AppBar(
        title: const Text('Beranda Petugas'),
        actions: [
          Padding(
            padding: const EdgeInsets.only(right: 12),
            child: Center(
              child: SizedBox(
                height: 48,
                child: TextButton.icon(
                  onPressed: busy ? null : _logout,
                  icon: const Icon(Icons.logout, size: 18, color: AppTheme.inkPrimary),
                  label: const Text(
                    'Keluar',
                    style: TextStyle(
                      color: AppTheme.inkPrimary,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
      body: SafeArea(
        child: RefreshIndicator(
          color: AppTheme.inkPrimary,
          onRefresh: _refreshLocalStats,
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              if (_bannerMessage != null) ...[
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: _bannerIsError ? AppTheme.scanRed : AppTheme.cardSlate,
                    border: Border.all(
                      color: _bannerIsError ? AppTheme.scanRed : AppTheme.borderSlate,
                      width: 1,
                    ),
                    borderRadius: BorderRadius.circular(4),
                  ),
                  child: Text(
                    _bannerMessage!,
                    style: TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w600,
                      color: _bannerIsError
                          ? AppTheme.backgroundWhite
                          : AppTheme.inkPrimary,
                    ),
                  ),
                ),
                const SizedBox(height: 16),
              ],
              Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: AppTheme.cardSlate,
                  border: Border.all(color: AppTheme.borderSlate, width: 1),
                  borderRadius: BorderRadius.circular(4),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'PETUGAS AKTIF',
                      style: TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w700,
                        letterSpacing: 0.8,
                        color: AppTheme.slateSecondary,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      _userName,
                      style: const TextStyle(
                        fontSize: 20,
                        fontWeight: FontWeight.w700,
                        color: AppTheme.inkPrimary,
                      ),
                    ),
                    if (_userEmail.isNotEmpty) ...[
                      const SizedBox(height: 2),
                      Text(
                        _userEmail,
                        style: const TextStyle(
                          fontSize: 13,
                          color: AppTheme.slateSecondary,
                        ),
                      ),
                    ],
                    const SizedBox(height: 10),
                    const Divider(height: 1, color: AppTheme.borderLight),
                    const SizedBox(height: 10),
                    Text(
                      'Batas Terlambat: ${_schedule.lateThresholdTime} • Scan Mulai: ${_schedule.checkInStart}',
                      style: const TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: AppTheme.inkPrimary,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      'Server Scan: ${_serverConfig.effectiveScanBaseUrl}',
                      style: const TextStyle(
                        fontSize: 12,
                        color: AppTheme.slateSecondary,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 16),
              Row(
                children: [
                  Expanded(
                    child: _StatCard(
                      label: 'Cache Siswa Offline',
                      value: '$_cachedStudentsCount',
                      subtext: _lastSyncAt != null
                          ? 'Terakhir diperbarui'
                          : 'Belum diunduh',
                      highlightAmber: false,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: _StatCard(
                      label: 'Antrean Offline',
                      value: '$_pendingQueueCount',
                      subtext: _pendingQueueCount > 0
                          ? 'Belum terkirim'
                          : 'Semua tersinkron',
                      highlightAmber: _pendingQueueCount > 0,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 20),
              ElevatedButton.icon(
                style: ElevatedButton.styleFrom(
                  minimumSize: const Size.fromHeight(56),
                  backgroundColor: AppTheme.inkPrimary,
                  foregroundColor: AppTheme.backgroundWhite,
                ),
                onPressed: _openScanner,
                icon: const Icon(Icons.qr_code_scanner, size: 24),
                label: const Text(
                  'MULAI SCAN KARTU QR',
                  style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
                ),
              ),
              const SizedBox(height: 12),
              OutlinedButton.icon(
                onPressed: busy ? null : _downloadLatestStudents,
                icon: _isSyncingCache
                    ? const SizedBox(
                        width: 18,
                        height: 18,
                        child: CircularProgressIndicator(
                          strokeWidth: 2,
                          color: AppTheme.inkPrimary,
                        ),
                      )
                    : const Icon(Icons.cloud_download_outlined, size: 20),
                label: Text(
                  _isSyncingCache
                      ? 'Mengunduh Data Siswa...'
                      : 'Download Data Siswa Terbaru',
                ),
              ),
              const SizedBox(height: 10),
              OutlinedButton.icon(
                onPressed: busy ? null : _sendOfflineQueue,
                icon: _isSyncingBatch
                    ? const SizedBox(
                        width: 18,
                        height: 18,
                        child: CircularProgressIndicator(
                          strokeWidth: 2,
                          color: AppTheme.inkPrimary,
                        ),
                      )
                    : const Icon(Icons.cloud_upload_outlined, size: 20),
                label: Text(
                  _isSyncingBatch
                      ? 'Mengirim Antrean...'
                      : 'Kirim Antrean Offline Sekarang ($_pendingQueueCount)',
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _StatCard extends StatelessWidget {
  const _StatCard({
    required this.label,
    required this.value,
    required this.subtext,
    required this.highlightAmber,
  });

  final String label;
  final String value;
  final String subtext;
  final bool highlightAmber;

  @override
  Widget build(BuildContext context) {
    final bgColor = highlightAmber ? AppTheme.scanAmber : AppTheme.cardSlate;
    final textColor =
        highlightAmber ? AppTheme.backgroundWhite : AppTheme.inkPrimary;
    final subColor =
        highlightAmber ? AppTheme.backgroundWhite : AppTheme.slateSecondary;

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: bgColor,
        border: Border.all(
          color: highlightAmber ? AppTheme.scanAmber : AppTheme.borderSlate,
          width: 1,
        ),
        borderRadius: BorderRadius.circular(4),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w600,
              color: subColor,
            ),
          ),
          const SizedBox(height: 8),
          Text(
            value,
            style: TextStyle(
              fontSize: 28,
              fontWeight: FontWeight.w700,
              color: textColor,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            subtext,
            style: TextStyle(fontSize: 11, color: subColor),
          ),
        ],
      ),
    );
  }
}
