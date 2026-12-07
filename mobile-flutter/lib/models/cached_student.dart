class CachedStudent {
  const CachedStudent({
    required this.id,
    required this.nis,
    required this.qrToken,
    required this.fullName,
    required this.className,
    required this.studentType,
    required this.isSuspended,
    this.suspensionReason,
  });

  factory CachedStudent.fromApiJson(Map<String, dynamic> json) {
    return CachedStudent(
      id: (json['id'] as num).toInt(),
      nis: (json['nis'] as String?) ?? '',
      qrToken: (json['qr_token'] as String?) ?? '',
      fullName: (json['full_name'] as String?) ?? '',
      className: (json['class_name'] as String?) ?? '-',
      studentType: (json['student_type'] as String?) ?? 'reguler',
      isSuspended: (json['is_suspended'] as bool?) ?? false,
      suspensionReason: json['suspension_reason'] as String?,
    );
  }

  factory CachedStudent.fromDbMap(Map<String, Object?> map) {
    return CachedStudent(
      id: (map['id'] as num).toInt(),
      nis: (map['nis'] as String?) ?? '',
      qrToken: (map['qr_token'] as String?) ?? '',
      fullName: (map['full_name'] as String?) ?? '',
      className: (map['class_name'] as String?) ?? '-',
      studentType: (map['student_type'] as String?) ?? 'reguler',
      isSuspended: ((map['is_suspended'] as num?) ?? 0) == 1,
      suspensionReason: map['suspension_reason'] as String?,
    );
  }

  final int id;
  final String nis;
  final String qrToken;
  final String fullName;
  final String className;
  final String studentType;
  final bool isSuspended;
  final String? suspensionReason;

  Map<String, Object?> toDbMap() {
    return {
      'id': id,
      'nis': nis,
      'qr_token': qrToken,
      'full_name': fullName,
      'class_name': className,
      'student_type': studentType,
      'is_suspended': isSuspended ? 1 : 0,
      'suspension_reason': suspensionReason,
    };
  }
}
