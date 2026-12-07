enum ScanVisualTone {
  allowedGreen,
  warningAmber,
  deniedRed,
}

class ScanResult {
  const ScanResult({
    required this.tone,
    required this.badgeLabel,
    required this.reasonCode,
    required this.message,
    required this.isOffline,
    this.studentName,
    this.studentNis,
    this.className,
    this.studentType,
    this.checkInTime,
  });

  factory ScanResult.fromApiResponse({
    required int statusCode,
    required Map<String, dynamic> json,
    required String fallbackTime,
  }) {
    final reasonCode = (json['reason_code'] as String?) ?? 'UNKNOWN';
    final audioCue = (json['audio_cue'] as String?) ?? '';
    final message = (json['message'] as String?) ?? 'Pemindaian diproses.';

    final studentMap = json['student'] is Map<String, dynamic>
        ? json['student'] as Map<String, dynamic>
        : null;
    final attendanceMap = json['attendance'] is Map<String, dynamic>
        ? json['attendance'] as Map<String, dynamic>
        : null;
    final existingMap = json['existing_attendance'] is Map<String, dynamic>
        ? json['existing_attendance'] as Map<String, dynamic>
        : null;

    final statusText = (attendanceMap?['status'] as String?) ??
        (existingMap?['status'] as String?) ??
        '';
    final checkIn = (attendanceMap?['check_in_time'] as String?) ??
        (existingMap?['check_in_time'] as String?) ??
        fallbackTime;

    ScanVisualTone tone;
    String badgeLabel;

    if (statusCode == 200) {
      if (statusText == 'telat' || audioCue == 'warning') {
        tone = ScanVisualTone.warningAmber;
        badgeLabel = 'LOLOS (TERLAMBAT)';
      } else {
        tone = ScanVisualTone.allowedGreen;
        badgeLabel = 'LOLOS (HADIR)';
      }
    } else if (statusCode == 409 ||
        reasonCode == 'DENIED_ALREADY_RECORDED' ||
        audioCue == 'warning') {
      tone = ScanVisualTone.warningAmber;
      badgeLabel = 'SUDAH TERCATAT (${statusText.toUpperCase()})';
    } else if (reasonCode == 'DENIED_SUSPENDED') {
      tone = ScanVisualTone.deniedRed;
      badgeLabel = 'DITOLAK (SKORSING)';
    } else if (reasonCode == 'DENIED_INVALID_QR') {
      tone = ScanVisualTone.deniedRed;
      badgeLabel = 'QR TIDAK DIKENALI';
    } else {
      tone = ScanVisualTone.deniedRed;
      badgeLabel = 'DITOLAK';
    }

    return ScanResult(
      tone: tone,
      badgeLabel: badgeLabel,
      reasonCode: reasonCode,
      message: message,
      isOffline: false,
      studentName: studentMap?['full_name'] as String?,
      studentNis: studentMap?['nis'] as String?,
      className: studentMap?['class_name'] as String?,
      studentType: studentMap?['student_type'] as String?,
      checkInTime: checkIn,
    );
  }

  final ScanVisualTone tone;
  final String badgeLabel;
  final String reasonCode;
  final String message;
  final bool isOffline;
  final String? studentName;
  final String? studentNis;
  final String? className;
  final String? studentType;
  final String? checkInTime;
}

class BatchErrorDetail {
  const BatchErrorDetail({
    required this.clientScanUuid,
    required this.qrToken,
    required this.reasonCode,
    required this.message,
  });

  factory BatchErrorDetail.fromJson(Map<String, dynamic> json) {
    return BatchErrorDetail(
      clientScanUuid: (json['client_scan_uuid'] as String?) ?? '',
      qrToken: (json['qr_token'] as String?) ?? '',
      reasonCode: (json['reason_code'] as String?) ?? '',
      message: (json['message'] as String?) ?? '',
    );
  }

  final String clientScanUuid;
  final String qrToken;
  final String reasonCode;
  final String message;
}

class BatchSyncSummary {
  const BatchSyncSummary({
    required this.processed,
    required this.inserted,
    required this.skippedDuplicates,
    required this.errors,
  });

  final int processed;
  final int inserted;
  final int skippedDuplicates;
  final List<BatchErrorDetail> errors;
}
