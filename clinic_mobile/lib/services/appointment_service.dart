import '../core/network/api_client.dart';
import '../core/storage/cache_store.dart';
import '../models/appointment.dart';
import '../models/json_utils.dart';
import 'cached_fetch.dart';

class AppointmentService {
  AppointmentService(this._api, this._cache);

  final ApiClient _api;
  final CacheStore _cache;

  /// Appointments for one day (`yyyy-MM-dd`). Doctors only receive their own.
  Future<CachedResult<List<Appointment>>> listForDate(String date, {required bool offline}) {
    return fetchWithCache(
      cache: _cache,
      key: 'appointments_$date',
      offline: offline,
      load: () => _api.get('/appointments', query: {'date': date, 'per_page': 100}),
      parse: (json) => asMapList(json['data']).map(Appointment.fromJson).toList(),
    );
  }

  Future<Appointment> get(int id) async {
    final body = await _api.get('/appointments/$id');
    return Appointment.fromJson(unwrapData(body));
  }

  /// [status] is one of scheduled, checked_in, in_consult, completed, cancelled
  /// (the API also accepts the aliases `arrived` and `start`).
  Future<Appointment> updateStatus(int id, String status, {String? note}) async {
    final body = await _api.patch('/appointments/$id/status', {
      'status': status,
      if (note != null && note.isNotEmpty) 'note': note,
    });
    return Appointment.fromJson(unwrapData(body));
  }

  Future<Appointment> reschedule(int id, {required String date, String? time}) async {
    final body = await _api.put('/appointments/$id', {
      'appointment_date': date,
      'slot_time': time,
    });
    return Appointment.fromJson(unwrapData(body));
  }
}
