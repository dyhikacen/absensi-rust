import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class SecureStorageService {
  SecureStorageService({FlutterSecureStorage? storage})
      : _storage = storage ??
            const FlutterSecureStorage(
              aOptions: AndroidOptions(encryptedSharedPreferences: true),
            );

  static const String _jwtTokenKey = 'jwt_token';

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
}
