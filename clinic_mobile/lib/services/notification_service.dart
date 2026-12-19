import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';

import '../config.dart';
import '../core/network/api_client.dart';
import '../models/app_notification.dart';

/// Push notifications are optional. Remote (FCM) push is a silent no-op unless
/// `AppConfig.enableFirebase` is true AND Firebase initialised successfully
/// (needs google-services.json and the Google Services Gradle plugin).
class NotificationService {
  NotificationService(this._api);

  final ApiClient _api;

  static bool _firebaseReady = false;
  static bool _localReady = false;
  static String? _registeredToken;
  static final _localPlugin = FlutterLocalNotificationsPlugin();

  static bool get isAvailable => AppConfig.enableFirebase && _firebaseReady;

  /// Called once from `main()`. Never throws.
  static Future<void> initialize() async {
    try {
      await _localPlugin.initialize(
        settings: const InitializationSettings(
          android: AndroidInitializationSettings('@mipmap/ic_launcher'),
        ),
      );
      _localReady = true;
    } catch (_) {
      _localReady = false;
    }

    if (!AppConfig.enableFirebase) {
      return;
    }

    try {
      await Firebase.initializeApp();
      _firebaseReady = true;
    } catch (_) {
      _firebaseReady = false;
      debugPrint('Firebase unavailable; push notifications disabled.');
    }
  }

  /// Foreground push messages, mapped to inbox entries.
  Stream<AppNotification> get incoming {
    if (!isAvailable) {
      return const Stream.empty();
    }
    return FirebaseMessaging.onMessage.map((message) {
      final notification = message.notification;
      return AppNotification(
        id: message.messageId ?? DateTime.now().microsecondsSinceEpoch.toString(),
        title: notification?.title ?? 'Best Clinic System',
        body: notification?.body ?? '',
        receivedAt: DateTime.now(),
      );
    });
  }

  /// Registers the FCM token with the API. Silently skipped when disabled.
  Future<void> registerDevice() async {
    if (!isAvailable) {
      return;
    }
    try {
      await FirebaseMessaging.instance.requestPermission();
      // The API stores FCM registration tokens; getToken() is still the way to get one.
      // ignore: deprecated_member_use
      final token = await FirebaseMessaging.instance.getToken();
      if (token == null || token.isEmpty) {
        return;
      }
      await _api.post('/device-tokens', {
        'token': token,
        'platform': 'android',
        'device_name': 'clinic_mobile',
      });
      _registeredToken = token;
    } catch (_) {
      // Push is a nice-to-have; never block the app on it.
    }
  }

  Future<void> unregisterDevice() async {
    final token = _registeredToken;
    if (!isAvailable || token == null) {
      return;
    }
    try {
      await _api.delete('/device-tokens', body: {'token': token});
    } catch (_) {}
    _registeredToken = null;
  }

  Future<void> showLocal(AppNotification notification) async {
    if (!_localReady) {
      return;
    }
    try {
      await _localPlugin.show(
        id: notification.id.hashCode & 0x7fffffff,
        title: notification.title,
        body: notification.body,
        notificationDetails: const NotificationDetails(
          android: AndroidNotificationDetails(
            'clinic_updates',
            'Best Clinic System updates',
            importance: Importance.high,
            priority: Priority.high,
          ),
        ),
      );
    } catch (_) {}
  }
}
