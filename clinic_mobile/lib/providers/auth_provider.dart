import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/network/api_exception.dart';
import '../models/user.dart';
import 'core_providers.dart';

enum AuthStatus { initializing, unauthenticated, needsClinic, authenticated }

class AuthState {
  const AuthState({required this.status, this.user, this.notice});

  final AuthStatus status;
  final User? user;

  /// One-shot message for the login screen (e.g. session expired).
  final String? notice;

  bool get isAuthenticated => status == AuthStatus.authenticated;
}

final authProvider = NotifierProvider<AuthNotifier, AuthState>(AuthNotifier.new);

/// Changes whenever the signed-in user or active clinic changes. Data
/// providers watch it so they reset on logout / clinic switch.
final sessionKeyProvider = Provider<String?>((ref) {
  final auth = ref.watch(authProvider);
  final user = auth.user;
  if (!auth.isAuthenticated || user == null) {
    return null;
  }
  return '${user.id}:${user.clinicId}';
});

class AuthNotifier extends Notifier<AuthState> {
  @override
  AuthState build() {
    Future.microtask(bootstrap);
    return const AuthState(status: AuthStatus.initializing);
  }

  Future<void> bootstrap() async {
    final api = ref.read(apiClientProvider);
    await api.loadToken();

    if (!api.hasToken) {
      state = const AuthState(status: AuthStatus.unauthenticated);
      return;
    }

    try {
      final result = await ref.read(authServiceProvider).me();
      await _completeSession(result.data);
    } on ApiException catch (error) {
      if (!error.isUnauthorized) {
        // Unreachable server and nothing cached: fall back to the login screen
        // but keep the token so a later launch can recover.
        state = AuthState(status: AuthStatus.unauthenticated, notice: error.message);
      }
    }
  }

  /// Returns an error message, or null on success.
  Future<String?> login({
    required String login,
    required String password,
    required bool rememberLogin,
  }) async {
    try {
      final result = await ref.read(authServiceProvider).login(login: login, password: password);
      if (result.token.isEmpty) {
        return 'Login failed. Please try again.';
      }
      await ref.read(apiClientProvider).setToken(result.token);
      await ref.read(appPreferencesProvider).writeRememberedLogin(rememberLogin ? login : null);
      await ref.read(cacheStoreProvider).clear();
      await _completeSession(result.user);
      if (state.isAuthenticated) {
        // Primes the offline copy of the user used on the next cold start.
        await refreshUser();
      }
      return null;
    } on ApiException catch (error) {
      return errorMessage(error);
    }
  }

  Future<String?> selectClinic(int clinicId) async {
    final previous = state.user;
    try {
      final user = await ref.read(authServiceProvider).selectClinic(clinicId);
      await ref.read(appPreferencesProvider).writePreferredClinic(user.id, clinicId);
      if (previous?.clinicId != null && previous?.clinicId != clinicId) {
        // Different tenant: drop everything cached for the old clinic.
        await ref.read(cacheStoreProvider).clear();
      }
      state = AuthState(status: AuthStatus.authenticated, user: user);
      await refreshUser();
      _registerDevice();
      return null;
    } on ApiException catch (error) {
      return errorMessage(error);
    }
  }

  /// Re-reads `/auth/me` (after profile edits).
  Future<void> refreshUser() async {
    try {
      final result = await ref.read(authServiceProvider).me();
      if (state.isAuthenticated) {
        state = AuthState(status: AuthStatus.authenticated, user: result.data);
      }
    } on ApiException {
      // Keep the current user.
    }
  }

  void updateUser(User user) {
    if (state.isAuthenticated) {
      state = AuthState(status: AuthStatus.authenticated, user: user);
    }
  }

  Future<String> forgotPassword(String email) => ref.read(authServiceProvider).forgotPassword(email);

  Future<void> logout() async {
    await ref.read(notificationServiceProvider).unregisterDevice();
    try {
      await ref.read(authServiceProvider).logout();
    } on ApiException {
      // Token is dropped locally regardless.
    }
    await _clearSession();
    state = const AuthState(status: AuthStatus.unauthenticated);
  }

  /// Invoked by the API client after a 401 (token already cleared).
  Future<void> handleUnauthorized() async {
    final wasSignedIn = state.status == AuthStatus.authenticated || state.status == AuthStatus.needsClinic;
    await _clearSession();
    state = AuthState(
      status: AuthStatus.unauthenticated,
      notice: wasSignedIn ? 'Your session expired. Please sign in again.' : null,
    );
  }

  Future<void> _clearSession() async {
    await ref.read(apiClientProvider).clearToken();
    await ref.read(cacheStoreProvider).clear();
  }

  Future<void> _completeSession(User user) async {
    var current = user;
    final memberships = user.memberships;

    if (memberships.length > 1) {
      final preferred = await ref.read(appPreferencesProvider).readPreferredClinic(user.id);
      final preferredIsValid = preferred != null && memberships.any((m) => m.clinicId == preferred);

      if (!preferredIsValid) {
        state = AuthState(status: AuthStatus.needsClinic, user: user);
        return;
      }
      if (preferred != user.clinicId) {
        current = await ref.read(authServiceProvider).selectClinic(preferred);
      }
    } else if (memberships.length == 1 && memberships.first.clinicId != user.clinicId) {
      current = await ref.read(authServiceProvider).selectClinic(memberships.first.clinicId);
    }

    state = AuthState(status: AuthStatus.authenticated, user: current);
    _registerDevice();
  }

  void _registerDevice() {
    ref.read(notificationServiceProvider).registerDevice();
  }
}
