import 'package:intl/intl.dart';

class TimeHelper {
  TimeHelper._();

  /// Formats [dateTime] as ISO-8601 with explicit `+HH:MM` offset (defaults to WIB `+07:00` if needed).
  static String formatIso8601WithOffset(DateTime dateTime) {
    final base = DateFormat('yyyy-MM-ddTHH:mm:ss').format(dateTime);
    final offset = dateTime.timeZoneOffset;
    final sign = offset.isNegative ? '-' : '+';
    final totalMinutes = offset.inMinutes.abs();
    final hours = (totalMinutes ~/ 60).toString().padLeft(2, '0');
    final minutes = (totalMinutes % 60).toString().padLeft(2, '0');

    return '$base$sign$hours:$minutes';
  }

  /// Formats [dateTime] to `YYYY-MM-DD`.
  static String formatDate(DateTime dateTime) {
    return DateFormat('yyyy-MM-dd').format(dateTime);
  }

  /// Formats [dateTime] to `HH:mm:ss`.
  static String formatTime(DateTime dateTime) {
    return DateFormat('HH:mm:ss').format(dateTime);
  }

  /// Returns `true` when [scannedAt] is strictly later than [lateThresholdTime] (`HH:mm:ss`).
  static bool isLate(DateTime scannedAt, String lateThresholdTime) {
    final currentHms = formatTime(scannedAt);
    final normalizedThreshold = lateThresholdTime.length == 5
        ? '$lateThresholdTime:00'
        : lateThresholdTime;

    return currentHms.compareTo(normalizedThreshold) > 0;
  }
}
