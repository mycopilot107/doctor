import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/utils/formatters.dart';
import '../../core/widgets/empty_view.dart';
import '../../core/widgets/page_body.dart';
import '../../providers/notifications_provider.dart';
import '../../services/notification_service.dart';

/// Local inbox of notification events (also works when push is disabled).
class NotificationsScreen extends ConsumerWidget {
  const NotificationsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final items = ref.watch(notificationsProvider);
    final notifier = ref.read(notificationsProvider.notifier);
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Notifications'),
        actions: [
          if (items.any((n) => !n.isRead))
            TextButton(onPressed: notifier.markAllRead, child: const Text('Mark all read')),
          if (items.isNotEmpty)
            IconButton(
              tooltip: 'Clear all',
              icon: const Icon(Icons.delete_sweep_outlined),
              onPressed: notifier.clearAll,
            ),
        ],
      ),
      body: items.isEmpty
          ? EmptyView(
              title: 'No notifications',
              message: NotificationService.isAvailable
                  ? 'New alerts from your clinic will appear here.'
                  : 'Push notifications are not enabled in this build.',
              icon: Icons.notifications_none,
            )
          : ListView.separated(
              padding: const EdgeInsets.all(16),
              itemCount: items.length,
              separatorBuilder: (_, _) => const SizedBox(height: 8),
              itemBuilder: (context, index) {
                final item = items[index];
                return PageBody(
                  child: Card(
                    child: ListTile(
                      onTap: () => notifier.markRead(item.id),
                      leading: Icon(
                        item.isRead ? Icons.notifications_none : Icons.notifications_active,
                        color: item.isRead ? theme.colorScheme.outline : theme.colorScheme.primary,
                      ),
                      title: Text(
                        item.title,
                        style: TextStyle(fontWeight: item.isRead ? FontWeight.normal : FontWeight.w700),
                      ),
                      subtitle: Text('${item.body}\n${formatDateTimeValue(item.receivedAt)}'),
                      isThreeLine: true,
                    ),
                  ),
                );
              },
            ),
    );
  }
}
