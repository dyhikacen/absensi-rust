import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;
import 'package:http/io_client.dart';

import '../models/cached_student.dart';
import '../models/scan_result.dart';
import '../models/school_schedule.dart';
import '../models/server_config.dart';
import '../utils/time_helper.dart';
import 'local_db_service.dart';
import 'secure_storage_service.dart';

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

class OfflineFallbackException implements Exception {
  OfflineFallbackException(this.reason);

  final String reason;
}

class ApiService {
  ApiService({
    http.Client? client,
    SecureStorageService? secureStorage,
    LocalDbService? localDb,
  })  : _client = client ?? _createDefaultHttpClient(),
        _secureStorage = secureStorage ?? SecureStorageService(),
        _localDb = localDb ?? LocalDbService.instance;

  static final ApiService instance = ApiService();

  static const Duration _connectTimeout = Duration(seconds: 10);
  static const Duration _receiveTimeout = Duration(seconds: 10);
  static const int _batchChunkSize = 100;

  final http.Client _client;
  final SecureStorageService _secureStorage;
  final LocalDbService _localDb;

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
  }

  Future<bool> hasStoredToken() async {
    final token = await _secureStorage.readJwtToken();
    return token != null && token.trim().isNotEmpty;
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
