import '../core/network/api_client.dart';
import '../core/storage/cache_store.dart';
import '../models/dashboard_summary.dart';
import '../models/json_utils.dart';
import 'cached_fetch.dart';

class DashboardService {
  DashboardService(this._api, this._cache);

  final ApiClient _api;
  final CacheStore _cache;

  Future<CachedResult<DashboardSummary>> fetch({required bool offline}) {
    return fetchWithCache(
      cache: _cache,
      key: 'dashboard',
      offline: offline,
      load: () => _api.get('/dashboard/summary'),
      parse: (json) => DashboardSummary.fromJson(unwrapData(json)),
    );
  }
}
