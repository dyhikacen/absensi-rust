import 'dart:convert';

class SchoolSchedule {
  const SchoolSchedule({
    required this.checkInStart,
    required this.lateThresholdTime,
    required this.autoAlpaTime,
    required this.isSchoolDay,
    required this.timezone,
  });

  factory SchoolSchedule.defaults() {
    return const SchoolSchedule(
      checkInStart: '06:00:00',
      lateThresholdTime: '07:00:00',
      autoAlpaTime: '14:00:00',
      isSchoolDay: true,
      timezone: 'Asia/Jakarta',
    );
  }

  factory SchoolSchedule.fromJson(Map<String, dynamic> json) {
    return SchoolSchedule(
      checkInStart: (json['check_in_start'] as String?) ?? '06:00:00',
      lateThresholdTime: (json['late_threshold_time'] as String?) ?? '07:00:00',
      autoAlpaTime: (json['auto_alpa_time'] as String?) ?? '14:00:00',
      isSchoolDay: (json['is_school_day'] as bool?) ?? true,
      timezone: (json['timezone'] as String?) ?? 'Asia/Jakarta',
    );
  }

  final String checkInStart;
  final String lateThresholdTime;
  final String autoAlpaTime;
  final bool isSchoolDay;
  final String timezone;

  Map<String, dynamic> toJson() {
    return {
      'check_in_start': checkInStart,
      'late_threshold_time': lateThresholdTime,
      'auto_alpa_time': autoAlpaTime,
      'is_school_day': isSchoolDay,
      'timezone': timezone,
    };
  }

  String toJsonString() => jsonEncode(toJson());

  static SchoolSchedule fromJsonString(String? raw) {
    if (raw == null || raw.trim().isEmpty) {
      return SchoolSchedule.defaults();
    }
    try {
      final decoded = jsonDecode(raw);
      if (decoded is Map<String, dynamic>) {
        return SchoolSchedule.fromJson(decoded);
      }
    } catch (_) {
      // Fallback to default schedule if stored JSON is corrupted.
    }
    return SchoolSchedule.defaults();
  }
}
