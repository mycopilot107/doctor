import 'dart:convert';
import 'dart:io';

import 'package:path_provider/path_provider.dart';

/// Result of a read that may have been served from the offline cache.
class CachedResult<T> {
  const CachedResult(this.data, {this.fromCache = false, this.savedAt});

  final T data;
  final bool fromCache;
  final DateTime? savedAt;
}

/// Tiny JSON file cache kept in the app's private support directory.
///
/// - Files are only readable by this app (Android app-private storage).
/// - Everything is deleted on logout / clinic switch via [clear].
/// - Contents are never logged. Binary documents are never stored.
class CacheStore {
  Directory? _dir;

  Future<Directory> _directory() async {
    final existing = _dir;
    if (existing != null) {
      return existing;
    }
    final base = await getApplicationSupportDirectory();
    final dir = Directory('${base.path}/clinic_cache');
    if (!await dir.exists()) {
      await dir.create(recursive: true);
    }
    return _dir = dir;
  }

  String _safe(String key) => key.replaceAll(RegExp(r'[^a-zA-Z0-9_\-]'), '_');

  Future<File> _file(String key) async => File('${(await _directory()).path}/${_safe(key)}.json');

  Future<void> write(String key, Object? json) async {
    try {
      final file = await _file(key);
      await file.writeAsString(
        jsonEncode({'saved_at': DateTime.now().toIso8601String(), 'data': json}),
        flush: true,
      );
    } catch (_) {
      // Cache is best effort.
    }
  }

  Future<CachedResult<dynamic>?> read(String key) async {
    try {
      final file = await _file(key);
      if (!await file.exists()) {
        return null;
      }
      final decoded = jsonDecode(await file.readAsString());
      if (decoded is! Map<String, dynamic>) {
        return null;
      }
      return CachedResult(
        decoded['data'],
        fromCache: true,
        savedAt: DateTime.tryParse('${decoded['saved_at']}'),
      );
    } catch (_) {
      return null;
    }
  }

  Future<void> remove(String key) async {
    try {
      final file = await _file(key);
      if (await file.exists()) {
        await file.delete();
      }
    } catch (_) {}
  }

  Future<void> clear() async {
    try {
      final dir = await _directory();
      if (await dir.exists()) {
        await dir.delete(recursive: true);
      }
      _dir = null;
    } catch (_) {}
  }
}
