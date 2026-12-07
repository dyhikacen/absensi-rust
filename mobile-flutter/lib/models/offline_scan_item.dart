class OfflineScanItem {
  const OfflineScanItem({
    this.id,
    required this.clientScanUuid,
    required this.qrToken,
    required this.scannedAt,
    required this.attendanceDate,
    required this.localStatus,
    required this.studentName,
    required this.studentNis,
    required this.className,
    required this.createdAt,
  });

  factory OfflineScanItem.fromDbMap(Map<String, Object?> map) {
    return OfflineScanItem(
      id: (map['id'] as num?)?.toInt(),
      clientScanUuid: (map['client_scan_uuid'] as String?) ?? '',
      qrToken: (map['qr_token'] as String?) ?? '',
      scannedAt: (map['scanned_at'] as String?) ?? '',
      attendanceDate: (map['attendance_date'] as String?) ?? '',
      localStatus: (map['local_status'] as String?) ?? 'hadir',
      studentName: (map['student_name'] as String?) ?? '',
      studentNis: (map['student_nis'] as String?) ?? '',
      className: (map['class_name'] as String?) ?? '-',
      createdAt: (map['created_at'] as String?) ?? '',
    );
  }

  final int? id;
  final String clientScanUuid;
  final String qrToken;
  final String scannedAt;
  final String attendanceDate;
  final String localStatus;
  final String studentName;
  final String studentNis;
  final String className;
  final String createdAt;

  Map<String, Object?> toDbMap() {
    return {
      if (id != null) 'id': id,
      'client_scan_uuid': clientScanUuid,
      'qr_token': qrToken,
      'scanned_at': scannedAt,
      'attendance_date': attendanceDate,
      'local_status': localStatus,
      'student_name': studentName,
      'student_nis': studentNis,
      'class_name': className,
      'created_at': createdAt,
    };
  }

  Map<String, dynamic> toBatchItemJson() {
    return {
      'client_scan_uuid': clientScanUuid,
      'qr_token': qrToken,
      'scanned_at': scannedAt,
    };
  }
}
