import 'package:path/path.dart' as p;
import 'package:sqflite/sqflite.dart';

import '../models/cached_student.dart';
import '../models/offline_scan_item.dart';
import '../models/school_schedule.dart';
import '../models/server_config.dart';

class LocalDbService {
  LocalDbService._();

  static final LocalDbService instance = LocalDbService._();

  static const String _dbName = 'absensi_qr_local.db';
  static const String _keyLaravelUrl = 'laravel_base_url';
  static const String _keyRustUrl = 'rust_base_url';
  static const String _keyUserName = 'user_name';
  static const String _keyUserEmail = 'user_email';
  static const String _keyUserRole = 'user_role';
  static const String _keyScheduleJson = 'school_schedule_json';
  static const String _keyLastCacheSyncAt = 'last_cache_sync_at';

  Database? _db;

  Future<Database> get database async {
    if (_db != null && _db!.isOpen) {
      return _db!;
    }
    final dbDir = await getDatabasesPath();
    final dbPath = p.join(dbDir, _dbName);
    _db = await openDatabase(
      dbPath,
      version: 1,
      onCreate: (db, version) async {
        await db.execute('''
          CREATE TABLE cached_students (
            id INTEGER PRIMARY KEY,
            nis TEXT NOT NULL,
            qr_token TEXT NOT NULL UNIQUE,
            full_name TEXT NOT NULL,
            class_name TEXT NOT NULL,
            student_type TEXT NOT NULL,
            is_suspended INTEGER NOT NULL DEFAULT 0,
            suspension_reason TEXT
          )
        ''');
        await db.execute(
          'CREATE INDEX idx_cached_students_qr ON cached_students (qr_token)',
        );

        await db.execute('''
          CREATE TABLE offline_queue (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_scan_uuid TEXT NOT NULL UNIQUE,
            qr_token TEXT NOT NULL,
            scanned_at TEXT NOT NULL,
            attendance_date TEXT NOT NULL,
            local_status TEXT NOT NULL,
            student_name TEXT NOT NULL,
            student_nis TEXT NOT NULL,
            class_name TEXT NOT NULL,
            created_at TEXT NOT NULL
          )
        ''');
        await db.execute(
          'CREATE INDEX idx_offline_queue_qr_date ON offline_queue (qr_token, attendance_date)',
        );

        await db.execute('''
          CREATE TABLE app_settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
          )
        ''');
      },
    );
    return _db!;
  }

  Future<void> setSetting(String key, String value) async {
    final db = await database;
    await db.insert(
      'app_settings',
      {'key': key, 'value': value},
      conflictAlgorithm: ConflictAlgorithm.replace,
    );
  }

  Future<String?> getSetting(String key) async {
    final db = await database;
    final rows = await db.query(
      'app_settings',
      columns: ['value'],
      where: 'key = ?',
      whereArgs: [key],
      limit: 1,
    );
    if (rows.isEmpty) {
      return null;
    }
    return rows.first['value'] as String?;
  }

  Future<void> saveServerConfig(ServerConfig config) async {
    final cleanLaravel = ServerConfig.sanitizeUrl(config.laravelBaseUrl);
    final cleanRust = ServerConfig.sanitizeUrl(config.rustBaseUrl);
    await setSetting(
      _keyLaravelUrl,
      cleanLaravel.isNotEmpty ? cleanLaravel : ServerConfig.productionBaseUrl,
    );
    await setSetting(
      _keyRustUrl,
      cleanRust.isNotEmpty ? cleanRust : ServerConfig.productionBaseUrl,
    );
  }

  /// Auto-migrates legacy local/dev URLs saved in local storage to production HTTPS.
  Future<void> migrateLegacyUrls() async {
    final storedLaravel = await getSetting(_keyLaravelUrl);
    final storedRust = await getSetting(_keyRustUrl);

    if (storedLaravel == null ||
        storedLaravel.trim().isEmpty ||
        ServerConfig.isLegacyLocalUrl(storedLaravel)) {
      await setSetting(_keyLaravelUrl, ServerConfig.productionBaseUrl);
    } else {
      final sanitized = ServerConfig.sanitizeUrl(storedLaravel);
      if (sanitized != storedLaravel) {
        await setSetting(_keyLaravelUrl, sanitized);
      }
    }

    if (storedRust == null ||
        storedRust.trim().isEmpty ||
        ServerConfig.isLegacyLocalUrl(storedRust)) {
      await setSetting(_keyRustUrl, ServerConfig.productionBaseUrl);
    } else {
      final sanitized = ServerConfig.sanitizeUrl(storedRust);
      if (sanitized != storedRust) {
        await setSetting(_keyRustUrl, sanitized);
      }
    }
  }

  Future<ServerConfig> getServerConfig() async {
    await migrateLegacyUrls();
    final laravelUrl = await getSetting(_keyLaravelUrl);
    final rustUrl = await getSetting(_keyRustUrl);
    final defaults = ServerConfig.defaults();

    final cleanLaravel = ServerConfig.sanitizeUrl(laravelUrl ?? '');
    final cleanRust = ServerConfig.sanitizeUrl(rustUrl ?? '');

    return ServerConfig(
      laravelBaseUrl:
          cleanLaravel.isNotEmpty ? cleanLaravel : defaults.laravelBaseUrl,
      rustBaseUrl: cleanRust.isNotEmpty ? cleanRust : defaults.rustBaseUrl,
    );
  }

  Future<void> saveUserProfile({
    required String name,
    required String email,
    required String role,
  }) async {
    await setSetting(_keyUserName, name);
    await setSetting(_keyUserEmail, email);
    await setSetting(_keyUserRole, role);
  }

  Future<Map<String, String>> getUserProfile() async {
    return {
      'name': (await getSetting(_keyUserName)) ?? 'Petugas Piket',
      'email': (await getSetting(_keyUserEmail)) ?? '',
      'role': (await getSetting(_keyUserRole)) ?? 'petugas',
    };
  }

  Future<void> saveSchoolSchedule(SchoolSchedule schedule) {
    return setSetting(_keyScheduleJson, schedule.toJsonString());
  }

  Future<SchoolSchedule> getSchoolSchedule() async {
    final raw = await getSetting(_keyScheduleJson);
    return SchoolSchedule.fromJsonString(raw);
  }

  Future<void> saveLastCacheSyncAt(String isoTimestamp) {
    return setSetting(_keyLastCacheSyncAt, isoTimestamp);
  }

  Future<String?> getLastCacheSyncAt() {
    return getSetting(_keyLastCacheSyncAt);
  }

  Future<void> replaceCachedStudents(List<CachedStudent> students) async {
    final db = await database;
    await db.transaction((txn) async {
      await txn.delete('cached_students');
      final batch = txn.batch();
      for (final student in students) {
        batch.insert(
          'cached_students',
          student.toDbMap(),
          conflictAlgorithm: ConflictAlgorithm.replace,
        );
      }
      await batch.commit(noResult: true);
    });
  }

  Future<CachedStudent?> findStudentByQrToken(String qrToken) async {
    final db = await database;
    final rows = await db.query(
      'cached_students',
      where: 'qr_token = ?',
      whereArgs: [qrToken],
      limit: 1,
    );
    if (rows.isEmpty) {
      return null;
    }
    return CachedStudent.fromDbMap(rows.first);
  }

  Future<int> countCachedStudents() async {
    final db = await database;
    final result = await db.rawQuery('SELECT COUNT(*) AS cnt FROM cached_students');
    return Sqflite.firstIntValue(result) ?? 0;
  }

  Future<void> enqueueOfflineScan(OfflineScanItem item) async {
    final db = await database;
    await db.insert(
      'offline_queue',
      item.toDbMap(),
      conflictAlgorithm: ConflictAlgorithm.ignore,
    );
  }

  Future<bool> hasLocalScanForTokenOnDate(
    String qrToken,
    String attendanceDate,
  ) async {
    final db = await database;
    final rows = await db.query(
      'offline_queue',
      columns: ['id'],
      where: 'qr_token = ? AND attendance_date = ?',
      whereArgs: [qrToken, attendanceDate],
      limit: 1,
    );
    return rows.isNotEmpty;
  }

  Future<List<OfflineScanItem>> getPendingScans() async {
    final db = await database;
    final rows = await db.query(
      'offline_queue',
      orderBy: 'id ASC',
    );
    return rows.map(OfflineScanItem.fromDbMap).toList();
  }

  Future<int> countPendingScans() async {
    final db = await database;
    final result = await db.rawQuery('SELECT COUNT(*) AS cnt FROM offline_queue');
    return Sqflite.firstIntValue(result) ?? 0;
  }

  Future<void> removeQueueItemsByUuids(List<String> uuids) async {
    if (uuids.isEmpty) {
      return;
    }
    final db = await database;
    await db.transaction((txn) async {
      const chunkSize = 100;
      for (var i = 0; i < uuids.length; i += chunkSize) {
        final chunk = uuids.sublist(
          i,
          i + chunkSize > uuids.length ? uuids.length : i + chunkSize,
        );
        final placeholders = List.filled(chunk.length, '?').join(',');
        await txn.delete(
          'offline_queue',
          where: 'client_scan_uuid IN ($placeholders)',
          whereArgs: chunk,
        );
      }
    });
  }

  Future<void> clearUserSession() async {
    final db = await database;
    await db.delete(
      'app_settings',
      where: 'key IN (?, ?, ?)',
      whereArgs: [_keyUserName, _keyUserEmail, _keyUserRole],
    );
  }
}
