import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;
import 'package:http/io_client.dart';

import '../models/cached_student.dart';
import '../models/parent_portal_models.dart';
import '../models/scan_result.dart';
import '../models/school_schedule.dart';
import '../models/server_config.dart';
import '../utils/time_helper.dart';
import 'local_db_service.dart';
import 'secure_storage_service.dart';
import 'session_preferences_service.dart';

class ApiException implements Exception {
  ApiException(this.message, {this.statusCode});

  final String message;
  final int? statusCode;

  @override
  String toString() => message;
}

class AuthExpiredException extends ApiException {
  AuthExpiredException([super.message = 'Sesi login berakhir. Silakan masuk ulang.'])
      : super(statusCode: 401);
}

class ParentAuthExpiredException extends AuthExpiredException {
  ParentAuthExpiredException([
    super.message = 'Sesi Portal Orang Tua berakhir atau PIN telah diubah. Silakan masuk ulang.',
  ]);
}

class ParentOfflineException extends ApiException {
  ParentOfflineException(super.message);
}

class OfflineFallbackException implements Exception {
  OfflineFallbackException(this.reason);

  final String reason;
}

class ApiService {
  ApiService({
    http.Client? client,
    SecureStorageService? secureStorage,
    LocalDbService? localDb,
    SessionPreferencesService? sessionPrefs,
  })  : _client = client ?? _createDefaultHttpClient(),
        _secureStorage = secureStorage ?? SecureStorageService(),
        _localDb = localDb ?? LocalDbService.instance,
        _sessionPrefs = sessionPrefs ?? SessionPreferencesService.instance;

  static final ApiService instance = ApiService();

  static const Duration _connectTimeout = Duration(seconds: 10);
  static const Duration _receiveTimeout = Duration(seconds: 10);
  static const int _batchChunkSize = 100;

  final http.Client _client;
  final SecureStorageService _secureStorage;
  final LocalDbService _localDb;
  final SessionPreferencesService _sessionPrefs;

  static http.Client _createDefaultHttpClient() {
    final ioHttpClient = HttpClient()
      ..connectionTimeout = _connectTimeout
      ..idleTimeout = const Duration(seconds: 15);
    return IOClient(ioHttpClient);
  }

  Future<void> login({
    required ServerConfig config,
    required String email,
    required String password,
  }) async {
    await _localDb.saveServerConfig(config);

    final uri = ServerConfig.buildEndpointUri(
      config.normalizedLaravelBaseUrl,
      '/api/v1/auth/login',
    );
    late http.Response response;
    try {
      response = await _client
          .post(
            uri,
            headers: const {
              'Accept': 'application/json',
              'Content-Type': 'application/json',
            },
            body: jsonEncode({
              'email': email.trim(),
              'password': password,
              'device_name': 'Flutter-Scanner-Android',
            }),
          )
          .timeout(_receiveTimeout);
    } on TimeoutException {
      throw ApiException('Koneksi ke server login timeout. Periksa jaringan.');
    } on SocketException {
      throw ApiException('Tidak dapat terhubung ke server (${config.normalizedLaravelBaseUrl}).');
    } on HandshakeException {
      throw ApiException('Koneksi HTTPS gagal (SSL handshake error).');
    } on TlsException {
      throw ApiException('Koneksi aman TLS gagal terhubung ke server.');
    } on http.ClientException catch (e) {
      throw ApiException('Gagal menghubungi server: ${e.message}');
    }

    final body = _decodeJsonMap(response.body);
    if (response.statusCode != 200 || (body['success'] != true)) {
      final msg = (body['message'] as String?) ??
          'Login gagal (HTTP ${response.statusCode}).';
      throw ApiException(msg, statusCode: response.statusCode);
    }

    final data = body['data'] as Map<String, dynamic>?;
    final token = data?['token'] as String?;
    final user = data?['user'] as Map<String, dynamic>?;
    final scheduleMap = data?['school_schedule'] as Map<String, dynamic>?;

    if (token == null || token.isEmpty || user == null) {
      throw ApiException('Respons login tidak lengkap dari server.');
    }

    await _secureStorage.saveJwtToken(token);
    await _sessionPrefs.saveActiveRole(AppUserRole.staff);
    await _localDb.saveUserProfile(
      name: (user['name'] as String?) ?? 'Petugas',
      email: (user['email'] as String?) ?? email.trim(),
      role: (user['role'] as String?) ?? 'petugas',
    );

    if (scheduleMap != null) {
      await _localDb.saveSchoolSchedule(SchoolSchedule.fromJson(scheduleMap));
    }
  }

  Future<int> syncOfflineCache() async {
    final token = await _requireToken();
    final config = await _localDb.getServerConfig();
    final uri = ServerConfig.buildEndpointUri(
      config.normalizedLaravelBaseUrl,
      '/api/v1/students/offline-cache',
    );

    late http.Response response;
    try {
      response = await _client
          .get(
            uri,
            headers: {
              'Accept': 'application/json',
              'Authorization': 'Bearer $token',
            },
          )
          .timeout(_receiveTimeout);
    } on TimeoutException {
      throw ApiException('Unduh cache siswa timeout.');
    } on SocketException {
      throw ApiException('Tidak dapat terhubung ke server.');
    } on HandshakeException {
      throw ApiException('Koneksi HTTPS gagal saat mengunduh data siswa.');
    } on TlsException {
      throw ApiException('Koneksi aman TLS gagal saat mengunduh data siswa.');
    } on http.ClientException catch (e) {
      throw ApiException('Gagal mengunduh cache: ${e.message}');
    }

    if (response.statusCode == 401) {
      throw AuthExpiredException();
    }

    final body = _decodeJsonMap(response.body);
    if (response.statusCode != 200 || body['success'] != true) {
      final msg = (body['message'] as String?) ??
          'Gagal mengambil data siswa (HTTP ${response.statusCode}).';
      throw ApiException(msg, statusCode: response.statusCode);
    }

    final data = body['data'] as Map<String, dynamic>? ?? const {};
    final scheduleMap = data['school_schedule'] as Map<String, dynamic>?;
    if (scheduleMap != null) {
      await _localDb.saveSchoolSchedule(SchoolSchedule.fromJson(scheduleMap));
    }

    final rawStudents = (data['students'] as List<dynamic>?) ?? const [];
    final students = rawStudents
        .whereType<Map<String, dynamic>>()
        .map(CachedStudent.fromApiJson)
        .toList();

    await _localDb.replaceCachedStudents(students);
    await _localDb.saveLastCacheSyncAt(
      TimeHelper.formatIso8601WithOffset(DateTime.now()),
    );

    return students.length;
  }

  /// Sends a single scan to the backend with a 10-second connect & receive timeout.
  /// Throws [OfflineFallbackException] when network is unavailable or server returns 5xx.
  Future<ScanResult> sendSingleScan({
    required String qrToken,
    required String clientScanUuid,
    required DateTime scannedAt,
  }) async {
    final token = await _requireToken();
    final config = await _localDb.getServerConfig();
    final uri = ServerConfig.buildEndpointUri(
      config.effectiveScanBaseUrl,
      '/api/v1/scan',
    );
    final isoScannedAt = TimeHelper.formatIso8601WithOffset(scannedAt);

    late http.Response response;
    try {
      response = await _client
          .post(
            uri,
            headers: {
              'Accept': 'application/json',
              'Content-Type': 'application/json',
              'Authorization': 'Bearer $token',
            },
            body: jsonEncode({
              'qr_token': qrToken,
              'client_scan_uuid': clientScanUuid,
              'scanned_at': isoScannedAt,
            }),
          )
          .timeout(_receiveTimeout);
    } on TimeoutException {
      throw OfflineFallbackException('Koneksi scan timeout.');
    } on SocketException {
      throw OfflineFallbackException('Jaringan tidak terjangkau.');
    } on HandshakeException {
      throw OfflineFallbackException('Koneksi HTTPS terputus saat handshake.');
    } on TlsException {
      throw OfflineFallbackException('Koneksi aman TLS terputus.');
    } on http.ClientException catch (e) {
      throw OfflineFallbackException('Gagal terhubung ke server: ${e.message}');
    }

    if (response.statusCode == 401) {
      throw AuthExpiredException();
    }

    if (response.statusCode >= 500) {
      throw OfflineFallbackException(
        'Server mengalami gangguan sementara (HTTP ${response.statusCode}).',
      );
    }

    final body = _decodeJsonMap(response.body);
    return ScanResult.fromApiResponse(
      statusCode: response.statusCode,
      json: body,
      fallbackTime: TimeHelper.formatTime(scannedAt),
    );
  }

  /// Sends pending offline scans in idempotent chunks of up to 100 items.
  Future<BatchSyncSummary> syncOfflineBatch() async {
    final pending = await _localDb.getPendingScans();
    if (pending.isEmpty) {
      return const BatchSyncSummary(
        processed: 0,
        inserted: 0,
        skippedDuplicates: 0,
        errors: [],
      );
    }

    final token = await _requireToken();
    final config = await _localDb.getServerConfig();
    final uri = ServerConfig.buildEndpointUri(
      config.effectiveScanBaseUrl,
      '/api/v1/scan/batch',
    );

    var totalProcessed = 0;
    var totalInserted = 0;
    var totalSkipped = 0;
    final allErrors = <BatchErrorDetail>[];

    for (var i = 0; i < pending.length; i += _batchChunkSize) {
      final chunk = pending.sublist(
        i,
        i + _batchChunkSize > pending.length ? pending.length : i + _batchChunkSize,
      );

      late http.Response response;
      try {
        response = await _client
            .post(
              uri,
              headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'Authorization': 'Bearer $token',
              },
              body: jsonEncode({
                'items': chunk.map((item) => item.toBatchItemJson()).toList(),
              }),
            )
            .timeout(_receiveTimeout);
      } on TimeoutException {
        throw ApiException('Sinkronisasi batch timeout. Antrean tetap aman tersimpan.');
      } on SocketException {
        throw ApiException('Tidak ada koneksi ke server scan (${config.effectiveScanBaseUrl}).');
      } on HandshakeException {
        throw ApiException('Koneksi HTTPS gagal saat sinkronisasi antrean.');
      } on TlsException {
        throw ApiException('Koneksi aman TLS gagal saat sinkronisasi antrean.');
      } on http.ClientException catch (e) {
        throw ApiException('Gagal mengirim antrean: ${e.message}');
      }

      if (response.statusCode == 401) {
        throw AuthExpiredException();
      }

      final body = _decodeJsonMap(response.body);
      if (response.statusCode != 200) {
        final msg = (body['message'] as String?) ??
            'Sinkronisasi batch gagal (HTTP ${response.statusCode}).';
        throw ApiException(msg, statusCode: response.statusCode);
      }

      totalProcessed += (body['processed'] as num?)?.toInt() ?? chunk.length;
      totalInserted += (body['inserted'] as num?)?.toInt() ?? 0;
      totalSkipped += (body['skipped_duplicates'] as num?)?.toInt() ?? 0;

      final rawErrors = (body['errors'] as List<dynamic>?) ?? const [];
      for (final err in rawErrors.whereType<Map<String, dynamic>>()) {
        allErrors.add(BatchErrorDetail.fromJson(err));
      }

      await _localDb.removeQueueItemsByUuids(
        chunk.map((item) => item.clientScanUuid).toList(),
      );
    }

    return BatchSyncSummary(
      processed: totalProcessed,
      inserted: totalInserted,
      skippedDuplicates: totalSkipped,
      errors: allErrors,
    );
  }

  Future<void> logout() async {
    await _secureStorage.deleteJwtToken();
    await _localDb.clearUserSession();
    await _sessionPrefs.clearActiveRole();
  }

  Future<bool> hasStoredToken() async {
    final token = await _secureStorage.readJwtToken();
    return token != null && token.trim().isNotEmpty;
  }

  /// Resolves which authenticated role should open on app startup (`staff`, `parent`, or `null`).
  Future<AppUserRole?> resolveStartupRole() async {
    final storedRole = await _sessionPrefs.getActiveRole();

    if (storedRole == AppUserRole.parent) {
      if (await _hasValidParentSession()) {
        return AppUserRole.parent;
      }
      if (await hasStoredToken()) {
        await _sessionPrefs.saveActiveRole(AppUserRole.staff);
        return AppUserRole.staff;
      }
      await _sessionPrefs.clearActiveRole();
      return null;
    }

    if (await hasStoredToken()) {
      return AppUserRole.staff;
    }

    if (await _hasValidParentSession()) {
      await _sessionPrefs.saveActiveRole(AppUserRole.parent);
      return AppUserRole.parent;
    }

    return null;
  }

  Future<bool> _hasValidParentSession() async {
    final children = await _sessionPrefs.getSavedChildren();
    if (children.isEmpty) {
      return false;
    }

    final activeNis = await _sessionPrefs.getActiveParentNis();
    if (activeNis != null) {
      final token = await _secureStorage.readParentToken(activeNis);
      if (token != null && token.trim().isNotEmpty) {
        return true;
      }
    }

    for (final child in children) {
      final token = await _secureStorage.readParentToken(child.nis);
      if (token != null && token.trim().isNotEmpty) {
        await _sessionPrefs.setActiveParentNis(child.nis);
        return true;
      }
    }

    return false;
  }

  Future<ParentStudentProfile> parentLogin({
    required ServerConfig config,
    required String nis,
    required String parentPin,
  }) async {
    await _localDb.saveServerConfig(config);

    final sanitizedPin = parentPin.replaceAll(RegExp(r'\D'), '');
    final uri = ServerConfig.buildEndpointUri(
      config.normalizedLaravelBaseUrl,
      '/api/v1/parent/login',
    );

    final response = await _executeHttp(
      () => _client
          .post(
            uri,
            headers: const {
              'Accept': 'application/json',
              'Content-Type': 'application/json',
            },
            body: jsonEncode({
              'nis': nis.trim(),
              'pin': sanitizedPin,
            }),
          )
          .timeout(_receiveTimeout),
      timeoutMessage: 'Koneksi ke server Portal Orang Tua timeout. Periksa jaringan.',
      offlineMessage:
          'Tidak dapat terhubung ke server (${config.normalizedLaravelBaseUrl}).',
      tlsMessage: 'Koneksi HTTPS gagal terhubung ke server.',
    );

    final body = _decodeJsonMap(response.body);
    if (response.statusCode != 200 || body['success'] != true) {
      final validationError = _extractValidationMessage(body);
      final msg = validationError ??
          (body['message'] as String?) ??
          'Login orang tua gagal (HTTP ${response.statusCode}).';
      throw ApiException(msg, statusCode: response.statusCode);
    }

    final data = body['data'] as Map<String, dynamic>?;
    final token = data?['token'] as String?;
    final studentMap = data?['student'] as Map<String, dynamic>?;

    if (token == null || token.trim().isEmpty || studentMap == null) {
      throw ApiException('Respons login orang tua tidak lengkap dari server.');
    }

    final profile = ParentStudentProfile.fromJson(studentMap);
    if (profile.nis.isEmpty) {
      throw ApiException('Data NIS anak tidak valid dari server.');
    }

    await _secureStorage.saveParentToken(profile.nis, token);
    await _sessionPrefs.upsertChildProfile(profile, makeActive: true);
    await _sessionPrefs.saveActiveRole(AppUserRole.parent);

    return profile;
  }

  Future<ParentDashboardData> fetchParentDashboard({
    int? month,
    int? year,
  }) async {
    final activeChild = await _sessionPrefs.getActiveChildProfile();
    if (activeChild == null) {
      throw ParentAuthExpiredException('Belum ada profil anak yang tersimpan.');
    }

    final token = await _secureStorage.readParentToken(activeChild.nis);
    if (token == null || token.trim().isEmpty) {
      throw ParentAuthExpiredException();
    }

    final config = await _localDb.getServerConfig();
    final baseUri = ServerConfig.buildEndpointUri(
      config.normalizedLaravelBaseUrl,
      '/api/v1/parent/dashboard',
    );
    final queryParams = <String, String>{
      if (month != null) 'month': month.toString(),
      if (year != null) 'year': year.toString(),
    };
    final uri = queryParams.isEmpty
        ? baseUri
        : baseUri.replace(queryParameters: queryParams);

    late http.Response response;
    try {
      response = await _client
          .get(
            uri,
            headers: {
              'Accept': 'application/json',
              'Authorization': 'Bearer $token',
            },
          )
          .timeout(_receiveTimeout);
    } on TimeoutException {
      throw ParentOfflineException(
        'Koneksi timeout saat memuat status kehadiran. Periksa jaringan lalu tarik layar ke bawah.',
      );
    } on SocketException {
      throw ParentOfflineException(
        'Sedang offline. Tidak dapat menghubungi server saat ini.',
      );
    } on HandshakeException {
      throw ParentOfflineException('Koneksi HTTPS terganggu (handshake gagal).');
    } on TlsException {
      throw ParentOfflineException('Koneksi aman TLS ke server terputus.');
    } on http.ClientException catch (e) {
      throw ParentOfflineException('Jaringan tidak tersedia: ${e.message}');
    }

    final body = _decodeJsonMap(response.body);
    if (response.statusCode == 401 ||
        (response.statusCode == 403 &&
            body['code'] == 'FORBIDDEN_PARENT_SCOPE')) {
      throw ParentAuthExpiredException(
        (body['message'] as String?) ??
            'Sesi Portal Orang Tua berakhir. Silakan login ulang.',
      );
    }

    if (response.statusCode != 200 || body['success'] != true) {
      final msg = (body['message'] as String?) ??
          'Gagal memuat data kehadiran anak (HTTP ${response.statusCode}).';
      throw ApiException(msg, statusCode: response.statusCode);
    }

    final data = body['data'] as Map<String, dynamic>?;
    if (data == null) {
      throw ApiException('Format data dashboard orang tua tidak valid.');
    }

    final dashboard = ParentDashboardData.fromJson(data);
    await _sessionPrefs.saveCachedDashboard(activeChild.nis, dashboard);
    await _sessionPrefs.upsertChildProfile(
      ParentStudentProfile(
        id: activeChild.id,
        nis: dashboard.student.nis.isNotEmpty
            ? dashboard.student.nis
            : activeChild.nis,
        name: dashboard.student.name,
        className: dashboard.student.className,
        studentType: dashboard.student.studentType,
      ),
      makeActive: false,
    );

    return dashboard;
  }

  Future<ParentDashboardData?> loadCachedParentDashboard({
    int? month,
    int? year,
  }) async {
    final activeNis = await _sessionPrefs.getActiveParentNis();
    if (activeNis == null || activeNis.isEmpty) {
      return null;
    }
    return _sessionPrefs.getCachedDashboard(
      activeNis,
      month: month,
      year: year,
    );
  }

  Future<List<ParentStudentProfile>> getSavedChildren() {
    return _sessionPrefs.getSavedChildren();
  }

  Future<ParentStudentProfile?> getActiveChildProfile() {
    return _sessionPrefs.getActiveChildProfile();
  }

  Future<void> switchActiveChild(String nis) async {
    final token = await _secureStorage.readParentToken(nis);
    if (token == null || token.trim().isEmpty) {
      throw ParentAuthExpiredException(
        'Token akses untuk anak ber-NIS $nis sudah tidak tersedia. Silakan masuk ulang.',
      );
    }
    await _sessionPrefs.setActiveParentNis(nis);
    await _sessionPrefs.saveActiveRole(AppUserRole.parent);
  }

  Future<ParentStudentProfile?> parentLogout({
    String? nis,
    bool allAccounts = false,
  }) async {
    final config = await _localDb.getServerConfig();
    final logoutUri = ServerConfig.buildEndpointUri(
      config.normalizedLaravelBaseUrl,
      '/api/v1/parent/logout',
    );

    if (allAccounts) {
      final children = await _sessionPrefs.getSavedChildren();
      for (final child in children) {
        final token = await _secureStorage.readParentToken(child.nis);
        if (token != null && token.trim().isNotEmpty) {
          await _bestEffortParentLogout(logoutUri, token);
        }
      }
      await _secureStorage.deleteAllParentTokens(
        children.map((item) => item.nis),
      );
      await _sessionPrefs.clearAllParentAccounts();
      await _sessionPrefs.clearActiveRole();
      return null;
    }

    final targetNis = nis ?? await _sessionPrefs.getActiveParentNis();
    if (targetNis != null && targetNis.isNotEmpty) {
      final token = await _secureStorage.readParentToken(targetNis);
      if (token != null && token.trim().isNotEmpty) {
        await _bestEffortParentLogout(logoutUri, token);
      }
      await _secureStorage.deleteParentToken(targetNis);
      final nextActive = await _sessionPrefs.removeChildProfile(targetNis);
      if (nextActive == null) {
        await _sessionPrefs.clearActiveRole();
      }
      return nextActive;
    }

    await _sessionPrefs.clearActiveRole();
    return null;
  }

  Future<void> _bestEffortParentLogout(Uri logoutUri, String token) async {
    try {
      await _client
          .post(
            logoutUri,
            headers: {
              'Accept': 'application/json',
              'Authorization': 'Bearer $token',
            },
          )
          .timeout(const Duration(seconds: 4));
    } catch (_) {
      // Logout lokal tetap berjalan meskipun perangkat sedang offline.
    }
  }

  Future<http.Response> _executeHttp(
    Future<http.Response> Function() requestFn, {
    required String timeoutMessage,
    required String offlineMessage,
    required String tlsMessage,
  }) async {
    try {
      return await requestFn();
    } on TimeoutException {
      throw ApiException(timeoutMessage);
    } on SocketException {
      throw ApiException(offlineMessage);
    } on HandshakeException {
      throw ApiException(tlsMessage);
    } on TlsException {
      throw ApiException(tlsMessage);
    } on http.ClientException catch (e) {
      throw ApiException('Gagal menghubungi server: ${e.message}');
    }
  }

  String? _extractValidationMessage(Map<String, dynamic> body) {
    final data = body['data'];
    if (data is Map<String, dynamic>) {
      final errors = data['errors'];
      if (errors is Map<String, dynamic>) {
        for (final value in errors.values) {
          if (value is List && value.isNotEmpty && value.first is String) {
            return value.first as String;
          }
        }
      }
    }
    return null;
  }

  Future<String> _requireToken() async {
    final token = await _secureStorage.readJwtToken();
    if (token == null || token.trim().isEmpty) {
      throw AuthExpiredException();
    }
    return token;
  }

  Map<String, dynamic> _decodeJsonMap(String raw) {
    if (raw.trim().isEmpty) {
      return const {};
    }
    try {
      final decoded = jsonDecode(raw);
      if (decoded is Map<String, dynamic>) {
        return decoded;
      }
    } catch (_) {
      // Return empty map if non-JSON body was returned.
    }
    return const {};
  }
}
