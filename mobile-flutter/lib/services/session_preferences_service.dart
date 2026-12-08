import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

import '../models/parent_portal_models.dart';

class SessionPreferencesService {
  SessionPreferencesService({SharedPreferences? prefs})
      : _injectedPrefs = prefs;

  static final SessionPreferencesService instance = SessionPreferencesService();

  static const String keyAuthRole = 'auth_role';
  static const String keyParentAccounts = 'parent_accounts_json';
  static const String keyActiveParentNis = 'active_parent_nis';
  static const String _dashboardCachePrefix = 'parent_dashboard_cache_';

  final SharedPreferences? _injectedPrefs;

  Future<SharedPreferences> _getPrefs() async {
    if (_injectedPrefs != null) {
      return _injectedPrefs;
    }
    return SharedPreferences.getInstance();
  }

  Future<void> saveActiveRole(AppUserRole role) async {
    final prefs = await _getPrefs();
    await prefs.setString(
      keyAuthRole,
      role == AppUserRole.parent ? 'parent' : 'staff',
    );
  }

  Future<AppUserRole?> getActiveRole() async {
    final prefs = await _getPrefs();
    final raw = prefs.getString(keyAuthRole)?.trim().toLowerCase();
    if (raw == 'parent') {
      return AppUserRole.parent;
    }
    if (raw == 'staff') {
      return AppUserRole.staff;
    }
    return null;
  }

  Future<void> clearActiveRole() async {
    final prefs = await _getPrefs();
    await prefs.remove(keyAuthRole);
  }

  Future<List<ParentStudentProfile>> getSavedChildren() async {
    final prefs = await _getPrefs();
    final raw = prefs.getString(keyParentAccounts);
    if (raw == null || raw.trim().isEmpty) {
      return const [];
    }
    try {
      final decoded = jsonDecode(raw);
      if (decoded is! List) {
        return const [];
      }
      return decoded
          .whereType<Map<String, dynamic>>()
          .map(ParentStudentProfile.fromJson)
          .where((item) => item.nis.isNotEmpty)
          .toList();
    } catch (_) {
      return const [];
    }
  }

  Future<void> upsertChildProfile(
    ParentStudentProfile profile, {
    bool makeActive = true,
  }) async {
    final prefs = await _getPrefs();
    final existing = await getSavedChildren();
    final updated = <ParentStudentProfile>[
      for (final item in existing)
        if (item.nis != profile.nis) item,
      profile,
    ];
    await prefs.setString(
      keyParentAccounts,
      jsonEncode(updated.map((item) => item.toJson()).toList()),
    );
    if (makeActive) {
      await prefs.setString(keyActiveParentNis, profile.nis);
    }
  }

  Future<String?> getActiveParentNis() async {
    final prefs = await _getPrefs();
    final stored = prefs.getString(keyActiveParentNis)?.trim();
    if (stored != null && stored.isNotEmpty) {
      return stored;
    }
    final children = await getSavedChildren();
    return children.isNotEmpty ? children.first.nis : null;
  }

  Future<ParentStudentProfile?> getActiveChildProfile() async {
    final children = await getSavedChildren();
    if (children.isEmpty) {
      return null;
    }
    final activeNis = await getActiveParentNis();
    if (activeNis != null) {
      for (final child in children) {
        if (child.nis == activeNis) {
          return child;
        }
      }
    }
    return children.first;
  }

  Future<void> setActiveParentNis(String nis) async {
    final prefs = await _getPrefs();
    await prefs.setString(keyActiveParentNis, nis.trim());
  }

  Future<ParentStudentProfile?> removeChildProfile(String nis) async {
    final prefs = await _getPrefs();
    final existing = await getSavedChildren();
    final remaining = existing.where((item) => item.nis != nis).toList();
    await prefs.setString(
      keyParentAccounts,
      jsonEncode(remaining.map((item) => item.toJson()).toList()),
    );
    await _removeCacheForNis(prefs, nis);

    if (remaining.isEmpty) {
      await prefs.remove(keyActiveParentNis);
      return null;
    }

    final currentActive = prefs.getString(keyActiveParentNis);
    if (currentActive == nis ||
        !remaining.any((item) => item.nis == currentActive)) {
      await prefs.setString(keyActiveParentNis, remaining.first.nis);
      return remaining.first;
    }

    return remaining.firstWhere((item) => item.nis == currentActive);
  }

  Future<void> clearAllParentAccounts() async {
    final prefs = await _getPrefs();
    final children = await getSavedChildren();
    for (final child in children) {
      await _removeCacheForNis(prefs, child.nis);
    }
    await prefs.remove(keyParentAccounts);
    await prefs.remove(keyActiveParentNis);
  }

  Future<void> saveCachedDashboard(
    String nis,
    ParentDashboardData dashboard,
  ) async {
    final prefs = await _getPrefs();
    final payload = jsonEncode(dashboard.toJson());
    await prefs.setString('$_dashboardCachePrefix${nis}_latest', payload);
    await prefs.setString(
      '$_dashboardCachePrefix${nis}_${dashboard.period.year}_${dashboard.period.month}',
      payload,
    );
  }

  Future<ParentDashboardData?> getCachedDashboard(
    String nis, {
    int? month,
    int? year,
  }) async {
    final prefs = await _getPrefs();
    String? raw;
    if (month != null && year != null) {
      raw = prefs.getString('$_dashboardCachePrefix${nis}_${year}_$month');
    }
    raw ??= prefs.getString('$_dashboardCachePrefix${nis}_latest');
    if (raw == null || raw.trim().isEmpty) {
      return null;
    }
    try {
      final decoded = jsonDecode(raw);
      if (decoded is Map<String, dynamic>) {
        return ParentDashboardData.fromJson(decoded);
      }
    } catch (_) {
      // Ignore corrupt cache entries.
    }
    return null;
  }

  Future<void> _removeCacheForNis(SharedPreferences prefs, String nis) async {
    final prefix = '$_dashboardCachePrefix$nis';
    for (final key in prefs.getKeys().toList()) {
      if (key.startsWith(prefix)) {
        await prefs.remove(key);
      }
    }
  }
}
