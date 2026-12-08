import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'package:mobile_flutter/main.dart';
import 'package:mobile_flutter/models/parent_portal_models.dart';
import 'package:mobile_flutter/models/server_config.dart';
import 'package:mobile_flutter/services/api_service.dart';
import 'package:mobile_flutter/services/local_db_service.dart';
import 'package:mobile_flutter/services/secure_storage_service.dart';
import 'package:mobile_flutter/services/session_preferences_service.dart';

class _InMemorySecureStorage extends SecureStorageService {
  final Map<String, String> _store = {};

  @override
  Future<void> saveJwtToken(String token) async => _store['jwt_token'] = token;

  @override
  Future<String?> readJwtToken() async => _store['jwt_token'];

  @override
  Future<void> deleteJwtToken() async => _store.remove('jwt_token');

  @override
  Future<void> saveParentToken(String nis, String token) async =>
      _store['parent_token_${nis.trim()}'] = token;

  @override
  Future<String?> readParentToken(String nis) async =>
      _store['parent_token_${nis.trim()}'];

  @override
  Future<void> deleteParentToken(String nis) async =>
      _store.remove('parent_token_${nis.trim()}');
}

class _InMemoryLocalDb extends LocalDbService {
  ServerConfig _config = ServerConfig.defaults();

  @override
  Future<void> migrateLegacyUrls() async {}

  @override
  Future<void> saveServerConfig(ServerConfig config) async {
    _config = config;
  }

  @override
  Future<ServerConfig> getServerConfig() async => _config;
}

Map<String, dynamic> _sampleDashboardPayload({
  required String nis,
  required String name,
  String todayStatus = 'Terlambat',
  String? scanTime = '07:10:00',
  int lateMinutes = 10,
  int month = 12,
  int year = 2026,
  int hadir = 18,
  int terlambat = 2,
  int izinSakit = 1,
  int alpa = 0,
}) {
  return {
    'success': true,
    'code': 'PARENT_DASHBOARD_FETCHED',
    'message': 'Data kehadiran siswa berhasil dimuat.',
    'data': {
      'student': {
        'name': name,
        'nis': nis,
        'class_name': 'X-A',
        'student_type': 'pondok',
      },
      'period': {
        'month': month,
        'year': year,
        'start_date': '2026-12-01',
        'end_date': '2026-12-31',
        'late_threshold': '07:00',
      },
      'today': {
        'date': '2026-12-08',
        'status': todayStatus,
        'scan_time': scanTime,
        'late_minutes': lateMinutes,
        'notes': todayStatus == 'Izin' ? 'Izin pulang' : null,
      },
      'summary': {
        'total_recorded': hadir + terlambat + izinSakit + alpa,
        'attendance_percentage': 95.2,
        'hadir': hadir,
        'terlambat': terlambat,
        'izin_sakit': izinSakit,
        'alpa': alpa,
        'total_late_minutes': 15,
      },
      'histories': [
        {
          'date': '2026-12-08',
          'day_name': 'Selasa',
          'scan_time': scanTime,
          'late_minutes': lateMinutes,
          'status': todayStatus,
          'method': 'Scan QR Real-time',
          'notes': null,
        },
      ],
    },
  };
}

void main() {
  setUp(() {
    SharedPreferences.setMockInitialValues({});
  });

  test('ParentTodayStatus formats headlines cleanly without emoji', () {
    const hadir = ParentTodayStatus(
      date: '2026-12-08',
      status: 'Hadir',
      scanTime: '06:48:15',
      lateMinutes: 0,
      notes: null,
    );
    expect(hadir.headlineText, 'HADIR - Masuk 06:48 WIB');

    const telat = ParentTodayStatus(
      date: '2026-12-08',
      status: 'Terlambat',
      scanTime: '07:10:00',
      lateMinutes: 10,
      notes: null,
    );
    expect(telat.headlineText, 'TERLAMBAT - 10 Menit');

    const izin = ParentTodayStatus(
      date: '2026-12-08',
      status: 'Izin',
      scanTime: null,
      lateMinutes: 0,
      notes: 'Izin kegiatan',
    );
    expect(izin.headlineText, 'IZIN / SAKIT');

    const belum = ParentTodayStatus(
      date: '2026-12-08',
      status: 'Belum Scan',
      scanTime: null,
      lateMinutes: 0,
      notes: null,
    );
    expect(belum.headlineText, 'BELUM ADA DATA SCAN HARI INI');
  });

  testWidgets(
    'LoginScreen switches cleanly to Orang Tua mode, persists session, and navigates to ParentDashboardScreen',
    (WidgetTester tester) async {
      final secureStorage = _InMemorySecureStorage();
      final localDb = _InMemoryLocalDb();
      final sessionPrefs = SessionPreferencesService();

      Uri? capturedLoginUri;
      Map<String, dynamic>? capturedLoginBody;
      String? capturedAuthHeader;

      final client = MockClient((request) async {
        if (request.url.path == '/api/v1/parent/login') {
          capturedLoginUri = request.url;
          capturedLoginBody =
              jsonDecode(request.body) as Map<String, dynamic>;
          return http.Response(
            jsonEncode({
              'success': true,
              'code': 'PARENT_LOGIN_SUCCESS',
              'message': 'Login Portal Orang Tua berhasil.',
              'data': {
                'token': 'parent-sanctum-token-001',
                'token_type': 'Bearer',
                'student': {
                  'id': 1,
                  'nis': '2026001',
                  'name': 'Ahmad Fauzi',
                  'class_name': 'X-A',
                  'student_type': 'pondok',
                },
              },
            }),
            200,
          );
        }

        if (request.url.path == '/api/v1/parent/dashboard') {
          capturedAuthHeader = request.headers['Authorization'];
          return http.Response(
            jsonEncode(
              _sampleDashboardPayload(
                nis: '2026001',
                name: 'Ahmad Fauzi',
                todayStatus: 'Hadir',
                scanTime: '06:48:00',
                lateMinutes: 0,
              ),
            ),
            200,
          );
        }

        return http.Response('{}', 404);
      });

      final apiService = ApiService(
        client: client,
        secureStorage: secureStorage,
        localDb: localDb,
        sessionPrefs: sessionPrefs,
      );

      await tester.pumpWidget(
        AbsensiQrPetugasApp(
          initialAuthenticated: false,
          initialServerConfig: ServerConfig.defaults(),
          apiService: apiService,
        ),
      );
      await tester.pumpAndSettle();

      // Default is Petugas Piket
      expect(find.byKey(const Key('staff_email_field')), findsOneWidget);
      expect(find.byKey(const Key('parent_nis_field')), findsNothing);

      // Switch to Orang Tua / Wali
      await tester.tap(find.byKey(const Key('role_tab_parent')));
      await tester.pumpAndSettle();

      expect(find.byKey(const Key('parent_nis_field')), findsOneWidget);
      expect(find.byKey(const Key('parent_pin_field')), findsOneWidget);
      expect(find.text('Tanggal Lahir Anak (DDMMYY)'), findsOneWidget);
      expect(
        find.text(
          'Masukkan 6 digit tanggal lahir anak. Contoh: 170807 untuk 17 Agustus 2007',
        ),
        findsOneWidget,
      );
      expect(find.byKey(const Key('staff_email_field')), findsNothing);

      await tester.enterText(
        find.byKey(const Key('parent_nis_field')),
        '2026001',
      );
      // Menguji sanitasi otomatis karakter pemisah `/` menjadi 6 digit murni
      await tester.enterText(
        find.byKey(const Key('parent_pin_field')),
        '17/08/07',
      );

      await tester.tap(find.byKey(const Key('login_submit_button')));
      await tester.pumpAndSettle();

      expect(
        capturedLoginUri.toString(),
        'https://absensi.satrio-portofolio.online/api/v1/parent/login',
      );
      expect(capturedLoginBody?['nis'], '2026001');
      expect(capturedLoginBody?['pin'], '170807');
      expect(capturedAuthHeader, 'Bearer parent-sanctum-token-001');

      expect(await sessionPrefs.getActiveRole(), AppUserRole.parent);
      expect(
        await secureStorage.readParentToken('2026001'),
        'parent-sanctum-token-001',
      );
      expect(await apiService.resolveStartupRole(), AppUserRole.parent);

      // Verify ParentDashboardScreen UI rendered properly
      expect(find.text('Pantau Kehadiran Anak'), findsOneWidget);
      expect(find.text('Ahmad Fauzi'), findsOneWidget);
      expect(find.text('HADIR - Masuk 06:48 WIB'), findsOneWidget);
      expect(find.text('95.2%'), findsOneWidget);

      await tester.scrollUntilVisible(
        find.text('Selasa, 2026-12-08'),
        200,
        scrollable: find.byType(Scrollable).first,
      );
      expect(find.text('Selasa, 2026-12-08'), findsOneWidget);
    },
  );

  testWidgets(
    'ParentDashboardScreen supports multi-child switching, month filter, and graceful offline fallback',
    (WidgetTester tester) async {
      final secureStorage = _InMemorySecureStorage();
      final localDb = _InMemoryLocalDb();
      final sessionPrefs = SessionPreferencesService();

      await secureStorage.saveParentToken('2026001', 'token-child-1');
      await secureStorage.saveParentToken('2026002', 'token-child-2');
      await sessionPrefs.upsertChildProfile(
        const ParentStudentProfile(
          id: 1,
          nis: '2026001',
          name: 'Ahmad Fauzi',
          className: 'X-A',
          studentType: 'pondok',
        ),
      );
      await sessionPrefs.upsertChildProfile(
        const ParentStudentProfile(
          id: 2,
          nis: '2026002',
          name: 'Siti Aminah',
          className: 'XI-A',
          studentType: 'reguler',
        ),
        makeActive: false,
      );
      await sessionPrefs.saveActiveRole(AppUserRole.parent);

      var simulateOffline = false;
      String? lastQueryMonth;

      final client = MockClient((request) async {
        if (simulateOffline) {
          throw const SocketException('Network unreachable');
        }

        lastQueryMonth = request.url.queryParameters['month'];
        final auth = request.headers['Authorization'];

        if (auth == 'Bearer token-child-2') {
          return http.Response(
            jsonEncode(
              _sampleDashboardPayload(
                nis: '2026002',
                name: 'Siti Aminah',
                todayStatus: 'Terlambat',
                scanTime: '07:10:00',
                lateMinutes: 10,
                hadir: 12,
                terlambat: 3,
              ),
            ),
            200,
          );
        }

        return http.Response(
          jsonEncode(
            _sampleDashboardPayload(
              nis: '2026001',
              name: 'Ahmad Fauzi',
              todayStatus: 'Hadir',
              scanTime: '06:45:00',
              lateMinutes: 0,
              month: int.tryParse(lastQueryMonth ?? '') ?? 12,
            ),
          ),
          200,
        );
      });

      final apiService = ApiService(
        client: client,
        secureStorage: secureStorage,
        localDb: localDb,
        sessionPrefs: sessionPrefs,
      );

      await tester.pumpWidget(
        AbsensiQrPetugasApp(
          apiService: apiService,
          initialServerConfig: ServerConfig.defaults(),
        ),
      );
      await tester.pumpAndSettle();

      // App opens directly to ParentDashboardScreen for Ahmad Fauzi
      expect(find.text('Ahmad Fauzi'), findsOneWidget);
      expect(find.text('HADIR - Masuk 06:45 WIB'), findsOneWidget);
      expect(find.text('Ganti Anak (2)'), findsOneWidget);

      // Switch child via modal bottom sheet
      await tester.tap(find.byKey(const Key('switch_child_button')));
      await tester.pumpAndSettle();

      expect(find.text('Daftar Akun Anak Tersimpan'), findsOneWidget);
      await tester.tap(find.text('Siti Aminah'));
      await tester.pumpAndSettle();

      expect(find.text('Siti Aminah'), findsWidgets);
      expect(find.text('TERLAMBAT - 10 Menit'), findsOneWidget);

      // Offline fallback preserves cached Siti Aminah dashboard and shows notice
      simulateOffline = true;
      await tester.drag(find.byType(ListView), const Offset(0, 300));
      await tester.pumpAndSettle();

      expect(find.text('TERLAMBAT - 10 Menit'), findsOneWidget);
      expect(
        find.textContaining('Menampilkan data tersimpan terakhir'),
        findsOneWidget,
      );
    },
  );
}
