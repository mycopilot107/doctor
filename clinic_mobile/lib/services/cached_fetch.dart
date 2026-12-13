import '../core/network/api_exception.dart';
import '../core/storage/cache_store.dart';

/// Loads JSON from the network and mirrors it into [CacheStore]; falls back to
/// the cached copy when the device is offline or the server is unreachable.
Future<CachedResult<T>> fetchWithCache<T>({
  required CacheStore cache,
  required String key,
  required bool offline,
  required Future<Map<String, dynamic>> Function() load,
  required T Function(Map<String, dynamic> json) parse,
  bool useCache = true,
}) async {
  if (useCache && offline) {
    final cached = await cache.read(key);
    if (cached != null && cached.data is Map) {
      return CachedResult(
        parse(Map<String, dynamic>.from(cached.data as Map)),
        fromCache: true,
        savedAt: cached.savedAt,
      );
    }
  }

  try {
    final json = await load();
    if (useCache) {
      await cache.write(key, json);
    }
    return CachedResult(parse(json));
  } on ApiException catch (error) {
    if (useCache && error.isNetworkError) {
      final cached = await cache.read(key);
      if (cached != null && cached.data is Map) {
        return CachedResult(
          parse(Map<String, dynamic>.from(cached.data as Map)),
          fromCache: true,
          savedAt: cached.savedAt,
        );
      }
    }
    rethrow;
  }
}
