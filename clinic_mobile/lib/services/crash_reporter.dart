import 'dart:convert';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;

import '../config.dart';
import '../core/storage/secure_storage.dart';

/// Sends uncaught Flutter/Dart errors to `POST /api/v1/client-errors`, where
/// they land in the server log (and Slack alerts) next to backend errors.
///
/// Release builds only; at most [_maxReportsPerRun] distinct errors per app
/// run. Reports carry the error type/message and stack trace, never request
/// bodies or form input. Reporting failures are swallowed.
class CrashReporter {
  CrashReporter._();

  static const _maxReportsPerRun = 10;
  static final Set<int> _reported = {};
  static final SecureStorage _storage = SecureStorage();

  static void install() {
    if (!kReleaseMode) {
      return;
    }

    final previousFlutterHandler = FlutterError.onError;
    FlutterError.onError = (details) {
      previousFlutterHandler?.call(details);
      report(details.exception, details.stack, fatal: false, context: details.context?.toDescription());
    };

    PlatformDispatcher.instance.onError = (error, stack) {
      report(error, stack, fatal: true);
      return true;
    };
  }

  static Future<void> report(Object error, StackTrace? stack, {bool fatal = false, String? context}) async {
    final message = _truncate('${error.runtimeType}: $error', 1000);
    final fingerprint = Object.hash(message, stack?.toString().split('\n').take(3).join());

    if (_reported.length >= _maxReportsPerRun || !_reported.add(fingerprint)) {
      return;
    }

    try {
      final token = await _storage.readToken();

      await http
          .post(
            Uri.parse('${AppConfig.apiBaseUrl}${AppConfig.apiPrefix}/client-errors'),
            headers: {
              'Accept': 'application/json',
              'Content-Type': 'application/json',
              if (token != null && token.isNotEmpty) 'Authorization': 'Bearer $token',
            },
            body: jsonEncode({
              'message': message,
              'stack': _truncate(stack?.toString() ?? '', 8000),
              'fatal': fatal,
              'app_version': AppConfig.appVersion,
              'platform': Platform.isIOS ? 'ios' : 'android',
              'os_version': _truncate(Platform.operatingSystemVersion, 60),
              'screen': context == null ? null : _truncate(context, 80),
            }),
          )
          .timeout(const Duration(seconds: 10));
    } catch (_) {
      // Never let crash reporting crash the app.
    }
  }

  static String _truncate(String value, int max) => value.length <= max ? value : value.substring(0, max);
}
