import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Holds the Sanctum token in the platform keystore.
class SecureStorage {
  SecureStorage([FlutterSecureStorage? storage])
      : _storage = storage ?? const FlutterSecureStorage();

  static const _tokenKey = 'sanctum_token';

  final FlutterSecureStorage _storage;

  Future<String?> readToken() async {
    try {
      return await _storage.read(key: _tokenKey);
    } catch (_) {
      return null;
    }
  }

  Future<void> writeToken(String token) => _storage.write(key: _tokenKey, value: token);

  Future<void> clear() async {
    try {
      await _storage.deleteAll();
    } catch (_) {
      // Nothing sensible to do; the token is also dropped from memory.
    }
  }
}

/// Non-sensitive preferences only (never tokens or passwords).
class AppPreferences {
  static const _rememberedEmailKey = 'remembered_login';
  static const _preferredClinicPrefix = 'preferred_clinic_';

  Future<String?> readRememberedLogin() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getString(_rememberedEmailKey);
  }

  Future<void> writeRememberedLogin(String? login) async {
    final prefs = await SharedPreferences.getInstance();
    if (login == null || login.isEmpty) {
      await prefs.remove(_rememberedEmailKey);
    } else {
      await prefs.setString(_rememberedEmailKey, login);
    }
  }

  Future<int?> readPreferredClinic(int userId) async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getInt('$_preferredClinicPrefix$userId');
  }

  Future<void> writePreferredClinic(int userId, int clinicId) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setInt('$_preferredClinicPrefix$userId', clinicId);
  }
}
