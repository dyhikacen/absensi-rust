import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class SecureStorageService {
  SecureStorageService({FlutterSecureStorage? storage})
      : _storage = storage ??
            const FlutterSecureStorage(
              aOptions: AndroidOptions(encryptedSharedPreferences: true),
            );

  static const String _jwtTokenKey = 'jwt_token';
  static const String _parentTokenPrefix = 'parent_token_';

  final FlutterSecureStorage _storage;

  Future<void> saveJwtToken(String token) {
    return _storage.write(key: _jwtTokenKey, value: token);
  }

  Future<String?> readJwtToken() {
    return _storage.read(key: _jwtTokenKey);
  }

  Future<void> deleteJwtToken() {
    return _storage.delete(key: _jwtTokenKey);
  }

  Future<void> saveParentToken(String nis, String token) {
    return _storage.write(key: '$_parentTokenPrefix${nis.trim()}', value: token);
  }

  Future<String?> readParentToken(String nis) {
    return _storage.read(key: '$_parentTokenPrefix${nis.trim()}');
  }

  Future<void> deleteParentToken(String nis) {
    return _storage.delete(key: '$_parentTokenPrefix${nis.trim()}');
  }

  Future<void> deleteAllParentTokens(Iterable<String> nisList) async {
    for (final nis in nisList) {
      await deleteParentToken(nis);
    }
  }
}
