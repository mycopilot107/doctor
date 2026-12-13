import '../core/network/api_client.dart';
import '../core/storage/cache_store.dart';
import '../models/json_utils.dart';
import '../models/user.dart';
import 'cached_fetch.dart';

class LoginResult {
  const LoginResult({required this.token, required this.user});

  final String token;
  final User user;
}

class AuthService {
  AuthService(this._api, this._cache);

  final ApiClient _api;
  final CacheStore _cache;

  Future<LoginResult> login({required String login, required String password}) async {
    final body = await _api.post('/auth/login', {
      'login': login,
      'password': password,
      'device_name': 'clinic_mobile_android',
    });

    return LoginResult(
      token: asString(body['token']) ?? '',
      user: User.fromJson(unwrapData(body['user'])),
    );
  }

  /// Current user; falls back to the cached copy when the server is unreachable.
  Future<CachedResult<User>> me() {
    return fetchWithCache(
      cache: _cache,
      key: 'me',
      offline: false,
      load: () => _api.get('/auth/me'),
      parse: (json) => User.fromJson(unwrapData(json)),
    );
  }

  Future<User> selectClinic(int clinicId) async {
    final body = await _api.post('/auth/select-clinic', {'clinic_id': clinicId});
    return User.fromJson(unwrapData(body));
  }

  Future<String> forgotPassword(String email) async {
    final body = await _api.post('/auth/forgot', {'email': email});
    return asString(body['message']) ?? 'If that email address is registered, a reset link has been sent.';
  }

  Future<void> logout() async {
    await _api.post('/auth/logout');
  }
}
