import '../core/network/api_client.dart';
import '../core/storage/cache_store.dart';
import '../models/json_utils.dart';
import '../models/page_result.dart';
import '../models/patient.dart';
import '../models/prescription.dart';
import 'cached_fetch.dart';

class PatientService {
  PatientService(this._api, this._cache);

  final ApiClient _api;
  final CacheStore _cache;

  static const pageSize = 30;

  /// Only the first page of the unfiltered list is cached for offline use.
  Future<CachedResult<PageResult<Patient>>> list({
    String query = '',
    int page = 1,
    required bool offline,
  }) {
    final cacheable = query.isEmpty && page == 1;

    return fetchWithCache(
      cache: _cache,
      key: 'patients',
      offline: offline && cacheable,
      useCache: cacheable,
      load: () => _api.get('/patients', query: {'q': query, 'page': page, 'per_page': pageSize}),
      parse: (json) => PageResult.parse(json, Patient.fromJson),
    );
  }

  Future<PatientDetail> detail(int id) async {
    final body = await _api.get('/patients/$id');
    return PatientDetail.fromJson(unwrapData(body));
  }

  Future<List<Prescription>> prescriptions(int patientId) async {
    final body = await _api.get('/patients/$patientId/prescriptions');
    return asMapList(body['data']).map(Prescription.fromJson).toList();
  }
}
