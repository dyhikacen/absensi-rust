enum AppUserRole {
  staff,
  parent,
}

class ParentStudentProfile {
  const ParentStudentProfile({
    this.id,
    required this.nis,
    required this.name,
    required this.className,
    required this.studentType,
  });

  final int? id;
  final String nis;
  final String name;
  final String className;
  final String studentType;

  String get studentTypeLabel =>
      studentType.toLowerCase() == 'pondok' ? 'Santri Pondok' : 'Reguler';

  factory ParentStudentProfile.fromJson(Map<String, dynamic> json) {
    return ParentStudentProfile(
      id: (json['id'] as num?)?.toInt(),
      nis: (json['nis'] as String?)?.trim() ?? '',
      name: ((json['name'] ?? json['full_name']) as String?)?.trim() ?? 'Siswa',
      className: (json['class_name'] as String?)?.trim() ?? '-',
      studentType: (json['student_type'] as String?)?.trim() ?? 'reguler',
    );
  }

  Map<String, dynamic> toJson() {
    return {
      if (id != null) 'id': id,
      'nis': nis,
      'name': name,
      'class_name': className,
      'student_type': studentType,
    };
  }
}

class ParentPeriodInfo {
  const ParentPeriodInfo({
    required this.month,
    required this.year,
    required this.startDate,
    required this.endDate,
    required this.lateThreshold,
  });

  final int month;
  final int year;
  final String startDate;
  final String endDate;
  final String lateThreshold;

  factory ParentPeriodInfo.fromJson(Map<String, dynamic> json) {
    final now = DateTime.now();
    return ParentPeriodInfo(
      month: (json['month'] as num?)?.toInt() ?? now.month,
      year: (json['year'] as num?)?.toInt() ?? now.year,
      startDate: (json['start_date'] as String?) ?? '',
      endDate: (json['end_date'] as String?) ?? '',
      lateThreshold: (json['late_threshold'] as String?) ?? '07:00',
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'month': month,
      'year': year,
      'start_date': startDate,
      'end_date': endDate,
      'late_threshold': lateThreshold,
    };
  }
}

class ParentTodayStatus {
  const ParentTodayStatus({
    required this.date,
    required this.status,
    required this.scanTime,
    required this.lateMinutes,
    required this.notes,
  });

  final String date;
  final String status;
  final String? scanTime;
  final int lateMinutes;
  final String? notes;

  String get normalizedStatus => status.trim().toLowerCase();

  String get headlineText {
    switch (normalizedStatus) {
      case 'hadir':
        if (scanTime != null && scanTime!.trim().isNotEmpty) {
          return 'HADIR - Masuk ${formatShortTime(scanTime!)} WIB';
        }
        return 'HADIR';
      case 'terlambat':
        if (lateMinutes > 0) {
          return 'TERLAMBAT - $lateMinutes Menit';
        }
        return 'TERLAMBAT';
      case 'izin':
        return 'IZIN / SAKIT';
      case 'sakit':
        return 'SAKIT';
      case 'alpa':
        return 'ALPA';
      default:
        return 'BELUM ADA DATA SCAN HARI INI';
    }
  }

  static String formatShortTime(String rawTime) {
    final trimmed = rawTime.trim();
    if (trimmed.length >= 5) {
      return trimmed.substring(0, 5);
    }
    return trimmed;
  }

  factory ParentTodayStatus.fromJson(Map<String, dynamic> json) {
    return ParentTodayStatus(
      date: (json['date'] as String?) ?? '',
      status: (json['status'] as String?) ?? 'Belum Scan',
      scanTime: json['scan_time'] as String?,
      lateMinutes: (json['late_minutes'] as num?)?.toInt() ?? 0,
      notes: json['notes'] as String?,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'date': date,
      'status': status,
      'scan_time': scanTime,
      'late_minutes': lateMinutes,
      'notes': notes,
    };
  }
}

class ParentMonthlySummary {
  const ParentMonthlySummary({
    required this.totalRecorded,
    required this.attendancePercentage,
    required this.hadir,
    required this.terlambat,
    required this.izinSakit,
    required this.alpa,
    required this.totalLateMinutes,
  });

  final int totalRecorded;
  final double attendancePercentage;
  final int hadir;
  final int terlambat;
  final int izinSakit;
  final int alpa;
  final int totalLateMinutes;

  factory ParentMonthlySummary.fromJson(Map<String, dynamic> json) {
    return ParentMonthlySummary(
      totalRecorded: (json['total_recorded'] as num?)?.toInt() ?? 0,
      attendancePercentage:
          (json['attendance_percentage'] as num?)?.toDouble() ?? 0.0,
      hadir: (json['hadir'] as num?)?.toInt() ?? 0,
      terlambat: (json['terlambat'] as num?)?.toInt() ?? 0,
      izinSakit: (json['izin_sakit'] as num?)?.toInt() ?? 0,
      alpa: (json['alpa'] as num?)?.toInt() ?? 0,
      totalLateMinutes: (json['total_late_minutes'] as num?)?.toInt() ?? 0,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'total_recorded': totalRecorded,
      'attendance_percentage': attendancePercentage,
      'hadir': hadir,
      'terlambat': terlambat,
      'izin_sakit': izinSakit,
      'alpa': alpa,
      'total_late_minutes': totalLateMinutes,
    };
  }
}

class ParentAttendanceHistoryItem {
  const ParentAttendanceHistoryItem({
    required this.date,
    required this.dayName,
    required this.scanTime,
    required this.lateMinutes,
    required this.status,
    required this.method,
    required this.notes,
  });

  final String date;
  final String dayName;
  final String? scanTime;
  final int lateMinutes;
  final String status;
  final String method;
  final String? notes;

  factory ParentAttendanceHistoryItem.fromJson(Map<String, dynamic> json) {
    return ParentAttendanceHistoryItem(
      date: (json['date'] as String?) ?? '',
      dayName: (json['day_name'] as String?) ?? '-',
      scanTime: json['scan_time'] as String?,
      lateMinutes: (json['late_minutes'] as num?)?.toInt() ?? 0,
      status: (json['status'] as String?) ?? '-',
      method: (json['method'] as String?) ?? '-',
      notes: json['notes'] as String?,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'date': date,
      'day_name': dayName,
      'scan_time': scanTime,
      'late_minutes': lateMinutes,
      'status': status,
      'method': method,
      'notes': notes,
    };
  }
}

class ParentDashboardData {
  const ParentDashboardData({
    required this.student,
    required this.period,
    required this.today,
    required this.summary,
    required this.histories,
  });

  final ParentStudentProfile student;
  final ParentPeriodInfo period;
  final ParentTodayStatus today;
  final ParentMonthlySummary summary;
  final List<ParentAttendanceHistoryItem> histories;

  factory ParentDashboardData.fromJson(Map<String, dynamic> json) {
    final rawHistories = (json['histories'] as List<dynamic>?) ?? const [];
    return ParentDashboardData(
      student: ParentStudentProfile.fromJson(
        (json['student'] as Map<String, dynamic>?) ?? const {},
      ),
      period: ParentPeriodInfo.fromJson(
        (json['period'] as Map<String, dynamic>?) ?? const {},
      ),
      today: ParentTodayStatus.fromJson(
        (json['today'] as Map<String, dynamic>?) ?? const {},
      ),
      summary: ParentMonthlySummary.fromJson(
        (json['summary'] as Map<String, dynamic>?) ?? const {},
      ),
      histories: rawHistories
          .whereType<Map<String, dynamic>>()
          .map(ParentAttendanceHistoryItem.fromJson)
          .toList(),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'student': student.toJson(),
      'period': period.toJson(),
      'today': today.toJson(),
      'summary': summary.toJson(),
      'histories': histories.map((item) => item.toJson()).toList(),
    };
  }
}
