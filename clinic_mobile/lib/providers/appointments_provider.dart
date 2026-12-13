import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../core/storage/cache_store.dart';
import '../models/appointment.dart';
import 'auth_provider.dart';
import 'connectivity_provider.dart';
import 'core_providers.dart';
import 'dashboard_provider.dart';

String formatApiDate(DateTime date) => DateFormat('yyyy-MM-dd').format(date);

DateTime dateOnly(DateTime date) => DateTime(date.year, date.month, date.day);

/// Day shown on the appointments list and calendar (shared).
final appointmentDateProvider =
    NotifierProvider<AppointmentDateNotifier, DateTime>(AppointmentDateNotifier.new);

class AppointmentDateNotifier extends Notifier<DateTime> {
  @override
  DateTime build() => dateOnly(DateTime.now());

  void select(DateTime date) => state = dateOnly(date);
}

/// Client-side status filter (null = all).
final appointmentStatusFilterProvider =
    NotifierProvider<AppointmentStatusFilterNotifier, String?>(AppointmentStatusFilterNotifier.new);

class AppointmentStatusFilterNotifier extends Notifier<String?> {
  @override
  String? build() => null;

  void select(String? status) => state = status;
}

final appointmentsProvider =
    AsyncNotifierProvider<AppointmentsNotifier, CachedResult<List<Appointment>>>(AppointmentsNotifier.new);

class AppointmentsNotifier extends AsyncNotifier<CachedResult<List<Appointment>>> {
  @override
  Future<CachedResult<List<Appointment>>> build() async {
    ref.watch(sessionKeyProvider);
    final date = ref.watch(appointmentDateProvider);

    ref.listen(connectivityProvider, (previous, next) {
      if (previous?.value == false && next.value == true && state.value?.fromCache == true) {
        refresh();
      }
    });

    return _load(date);
  }

  Future<CachedResult<List<Appointment>>> _load(DateTime date) {
    return ref
        .read(appointmentServiceProvider)
        .listForDate(formatApiDate(date), offline: ref.read(isOfflineProvider));
  }

  Future<Object?> refresh() async {
    try {
      state = AsyncData(await _load(ref.read(appointmentDateProvider)));
      return null;
    } catch (error, stackTrace) {
      if (state.value == null) {
        state = AsyncError(error, stackTrace);
      }
      return error;
    }
  }

  Future<Appointment> changeStatus(int id, String status, {String? note}) async {
    final updated = await ref.read(appointmentServiceProvider).updateStatus(id, status, note: note);
    _afterChange(id);
    return updated;
  }

  Future<Appointment> reschedule(int id, {required DateTime date, String? time}) async {
    final updated = await ref
        .read(appointmentServiceProvider)
        .reschedule(id, date: formatApiDate(date), time: time);
    _afterChange(id);
    return updated;
  }

  void _afterChange(int id) {
    ref.invalidate(appointmentDetailProvider(id));
    ref.invalidate(dashboardProvider);
    ref.invalidateSelf();
  }
}

final appointmentDetailProvider = FutureProvider.family<Appointment, int>((ref, id) {
  ref.watch(sessionKeyProvider);
  return ref.read(appointmentServiceProvider).get(id);
});
