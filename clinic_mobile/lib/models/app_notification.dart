import 'json_utils.dart';

/// Entry of the local notification inbox. Kept generic on purpose: only the
/// title/body delivered by the server are stored, and the inbox is wiped on
/// logout.
class AppNotification {
  const AppNotification({
    required this.id,
    required this.title,
    required this.body,
    required this.receivedAt,
    this.isRead = false,
  });

  final String id;
  final String title;
  final String body;
  final DateTime receivedAt;
  final bool isRead;

  AppNotification markRead() => AppNotification(
        id: id,
        title: title,
        body: body,
        receivedAt: receivedAt,
        isRead: true,
      );

  factory AppNotification.fromJson(Map<String, dynamic> json) {
    return AppNotification(
      id: asString(json['id']) ?? DateTime.now().microsecondsSinceEpoch.toString(),
      title: asString(json['title']) ?? 'Notification',
      body: asString(json['body']) ?? '',
      receivedAt: DateTime.tryParse('${json['received_at']}') ?? DateTime.now(),
      isRead: asBool(json['is_read']),
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'title': title,
        'body': body,
        'received_at': receivedAt.toIso8601String(),
        'is_read': isRead,
      };
}
