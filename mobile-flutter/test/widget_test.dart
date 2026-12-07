import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';

import 'package:mobile_flutter/main.dart';
import 'package:mobile_flutter/models/cached_student.dart';
import 'package:mobile_flutter/models/scan_result.dart';
import 'package:mobile_flutter/models/server_config.dart';
import 'package:mobile_flutter/services/api_service.dart';
import 'package:mobile_flutter/utils/time_helper.dart';

void main() {
  testWidgets(
    'Login screen stays clean by default and opens hidden server settings on gear tap or 5x header tap',
    (WidgetTester tester) async {
      final apiService = ApiService(
        client: MockClient((_) async => http.Response('{}', 200)),
      );

      await tester.pumpWidget(
        AbsensiQrPetugasApp(
          initialAuthenticated: false,
          initialServerConfig: ServerConfig.defaults(),
          apiService: apiService,
        ),
      );
      await tester.pumpAndSettle();

      expect(find.text('Absensi QR Sekolah & Pondok'), findsOneWidget);
      expect(find.text('MASUK'), findsOneWidget);
      expect(find.text('Base URL Laravel'), findsNothing);
      expect(find.text('Pengaturan URL Server API'), findsNothing);

      // Tap subtle gear icon -> opens advanced settings dialog
      await tester.tap(find.byKey(const Key('advanced_server_settings_button')));
      await tester.pumpAndSettle();
      expect(find.text('Pengaturan Server (Lanjutan)'), findsOneWidget);
      expect(find.text('Base URL Laravel'), findsOneWidget);
      expect(find.text('Base URL Rust Engine'), findsOneWidget);
      expect(find.text('Reset ke Produksi'), findsOneWidget);

      await tester.tap(find.text('Batal'));
      await tester.pumpAndSettle();
      expect(find.text('Pengaturan Server (Lanjutan)'), findsNothing);

      // Tap header 5 times -> also opens advanced settings dialog
      for (var i = 0; i < 5; i++) {
        await tester.tap(find.text('Absensi QR Sekolah & Pondok'));
        await tester.pump(const Duration(milliseconds: 50));
      }
      await tester.pumpAndSettle();
      expect(find.text('Pengaturan Server (Lanjutan)'), findsOneWidget);
    },
  );

  test('ServerConfig defaults to production HTTPS and sanitizes trailing slashes', () {
    final defaults = ServerConfig.defaults();
    expect(
      defaults.normalizedLaravelBaseUrl,
      'https://absensi.satrio-portofolio.online',
    );
    expect(
      defaults.effectiveScanBaseUrl,
      'https://absensi.satrio-portofolio.online',
    );

    expect(
      ServerConfig.sanitizeUrl('  https://absensi.satrio-portofolio.online///  '),
      'https://absensi.satrio-portofolio.online',
    );

    final uri = ServerConfig.buildEndpointUri(
      'https://absensi.satrio-portofolio.online///',
      '/api/v1/scan',
    );
    expect(uri.toString(), 'https://absensi.satrio-portofolio.online/api/v1/scan');
  });

  test('ServerConfig detects legacy local URLs for auto-migration', () {
    expect(ServerConfig.isLegacyLocalUrl('http://10.0.2.2'), isTrue);
    expect(ServerConfig.isLegacyLocalUrl('http://10.0.2.2:3000'), isTrue);
    expect(ServerConfig.isLegacyLocalUrl('http://192.168.1.10:8000'), isTrue);
    expect(ServerConfig.isLegacyLocalUrl('http://127.0.0.1:3000'), isTrue);
    expect(ServerConfig.isLegacyLocalUrl('http://localhost:8000'), isTrue);
    expect(ServerConfig.isLegacyLocalUrl('https://staging.example.com:8000'), isTrue);
    expect(
      ServerConfig.isLegacyLocalUrl('https://absensi.satrio-portofolio.online'),
      isFalse,
    );
  });

  test('TimeHelper evaluates late threshold accurately', () {
    final onTime = DateTime(2026, 12, 7, 7, 0, 0);
    final lateOneSec = DateTime(2026, 12, 7, 7, 0, 1);

    expect(TimeHelper.isLate(onTime, '07:00:00'), isFalse);
    expect(TimeHelper.isLate(lateOneSec, '07:00:00'), isTrue);
  });

  test('ScanResult maps 200, 403 suspended, and 409 already recorded', () {
    final allowed = ScanResult.fromApiResponse(
      statusCode: 200,
      json: {
        'decision': 'ALLOWED',
        'reason_code': 'ALLOWED_ON_TIME',
        'audio_cue': 'success',
        'message': 'Kehadiran tercatat: Tepat Waktu.',
        'attendance': {
          'status': 'hadir',
          'check_in_time': '06:45:12',
        },
        'student': {
          'id': 1,
          'nis': '2026001',
          'full_name': 'Ahmad Fauzi',
          'class_name': 'X-A',
          'student_type': 'pondok',
        },
      },
      fallbackTime: '06:45:12',
    );
    expect(allowed.tone, ScanVisualTone.allowedGreen);
    expect(allowed.studentName, 'Ahmad Fauzi');

    final suspended = ScanResult.fromApiResponse(
      statusCode: 403,
      json: {
        'decision': 'DENIED',
        'reason_code': 'DENIED_SUSPENDED',
        'audio_cue': 'alert_red',
        'message': 'Siswa sedang dalam masa skorsing: Masa skorsing 3 hari',
        'student': {
          'id': 3,
          'nis': '2026003',
          'full_name': 'Budi Santoso',
          'class_name': 'XI-IPA-1',
          'student_type': 'reguler',
        },
      },
      fallbackTime: '06:50:00',
    );
    expect(suspended.tone, ScanVisualTone.deniedRed);

    final already = ScanResult.fromApiResponse(
      statusCode: 409,
      json: {
        'decision': 'DENIED',
        'reason_code': 'DENIED_ALREADY_RECORDED',
        'audio_cue': 'warning',
        'message': "Siswa sudah memiliki catatan kehadiran hari ini dengan status 'izin'.",
        'existing_attendance': {
          'status': 'izin',
          'check_in_time': null,
        },
        'student': {
          'id': 4,
          'nis': '2026004',
          'full_name': 'Zaki Mubarak',
          'class_name': 'XI-IPA-1',
          'student_type': 'pondok',
        },
      },
      fallbackTime: '06:55:00',
    );
    expect(already.tone, ScanVisualTone.warningAmber);
  });

  test('CachedStudent round-trips SQLite map cleanly', () {
    final student = CachedStudent.fromApiJson({
      'id': 3,
      'nis': '2026003',
      'qr_token': 'TEST_QR_SKORSING_03',
      'full_name': 'Budi Santoso',
      'class_name': 'XI-IPA-1',
      'student_type': 'reguler',
      'is_suspended': true,
      'suspension_reason': 'Masa skorsing 3 hari',
    });

    final fromDb = CachedStudent.fromDbMap(student.toDbMap());
    expect(fromDb.isSuspended, isTrue);
    expect(fromDb.suspensionReason, 'Masa skorsing 3 hari');
    expect(fromDb.qrToken, 'TEST_QR_SKORSING_03');
  });
}
