import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../models/app_notification.dart';
import '../models/json_utils.dart';
import 'auth_provider.dart';
import 'core_providers.dart';

const _cacheKey = 'notifications';
const _maxStored = 100;

/// Local inbox of notification events (persisted in the offline cache,
/// wiped on logout).
final notificationsProvider =
    NotifierProvider<NotificationsNotifier, List<AppNotification>>(NotificationsNotifier.new);

final unreadNotificationsProvider = Provider<int>(
  (ref) => ref.watch(notificationsProvider).where((n) => !n.isRead).length,
);

class NotificationsNotifier extends Notifier<List<AppNotification>> {
  @override
  List<AppNotification> build() {
    final session = ref.watch(sessionKeyProvider);
    if (session == null) {
      return const [];
    }

    final service = ref.read(notificationServiceProvider);
    final subscription = service.incoming.listen((notification) {
      add(notification);
      service.showLocal(notification);
    });
    ref.onDispose(subscription.cancel);

    Future.microtask(_loadStored);
    return const [];
  }

  Future<void> _loadStored() async {
    final stored = await ref.read(cacheStoreProvider).read(_cacheKey);
    if (!ref.mounted || stored == null) {
      return;
    }
    final items = asMapList(asMap(stored.data)['items']).map(AppNotification.fromJson).toList();
    // Merge with anything that arrived while loading.
    final known = state.map((n) => n.id).toSet();
    state = [...state, ...items.where((n) => !known.contains(n.id))]
      ..sort((a, b) => b.receivedAt.compareTo(a.receivedAt));
  }

  void add(AppNotification notification) {
    state = [notification, ...state].take(_maxStored).toList();
    _persist();
  }

  void markAllRead() {
    state = state.map((n) => n.markRead()).toList();
    _persist();
  }

  void markRead(String id) {
    state = [for (final n in state) n.id == id ? n.markRead() : n];
    _persist();
  }

  void clearAll() {
    state = const [];
    _persist();
  }

  void _persist() {
    ref.read(cacheStoreProvider).write(_cacheKey, {'items': state.map((n) => n.toJson()).toList()});
  }
}
