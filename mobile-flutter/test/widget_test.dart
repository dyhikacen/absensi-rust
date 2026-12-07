import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

import 'package:mobile_flutter/main.dart';
import 'package:mobile_flutter/models/cached_student.dart';
import 'package:mobile_flutter/models/scan_result.dart';
import 'package:mobile_flutter/models/server_config.dart';
import 'package:mobile_flutter/services/api_service.dart';
import 'package:mobile_flutter/utils/time_helper.dart';

void main() {
  testWidgets('Login screen renders monochrome petugas form and server settings toggle', (WidgetTester tester) async {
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
    expect(find.text('Pengaturan URL Server API'), findsOneWidget);

    await tester.tap(find.text('Pengaturan URL Server API'));
    await tester.pumpAndSettle();
    expect(find.text('URL Server Utama (Laravel / Nginx)'), findsOneWidget);
    expect(find.text('URL Engine Rust (Opsional)'), findsOneWidget);
  });

  test('TimeHelper evaluates late threshold accurately', () {
    final onTime = DateTime(2026, 12, 7, 7, 0, 0);
    final lateOneSec = DateTime(2026, 12, 7, 7, 0, 1);

    expect(TimeHelper.isLate(onTime, '07:00:00'), isFalse);
    expect(TimeHelper.isLate(lateOneSec, '07:00:00'), isTrue);
  });

  test('ServerConfig resolves Nginx fallback vs explicit Rust URL', () {
    const separated = ServerConfig(
      laravelBaseUrl: 'http://192.168.1.10:8000/',
      rustBaseUrl: 'http://192.168.1.10:3000/',
    );
    expect(separated.normalizedLaravelBaseUrl, 'http://192.168.1.10:8000');
    expect(separated.effectiveScanBaseUrl, 'http://192.168.1.10:3000');

    const nginx = ServerConfig(
      laravelBaseUrl: 'https://absensi.sekolah.sch.id/',
      rustBaseUrl: '',
    );
    expect(nginx.effectiveScanBaseUrl, 'https://absensi.sekolah.sch.id');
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
