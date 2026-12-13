import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../models/patient.dart';
import '../models/prescription.dart';
import 'auth_provider.dart';
import 'connectivity_provider.dart';
import 'core_providers.dart';

class PatientsState {
  const PatientsState({
    this.items = const [],
    this.query = '',
    this.page = 1,
    this.hasMore = false,
    this.fromCache = false,
    this.isLoadingMore = false,
    this.isSearching = false,
  });

  final List<Patient> items;
  final String query;
  final int page;
  final bool hasMore;
  final bool fromCache;
  final bool isLoadingMore;
  final bool isSearching;

  PatientsState copyWith({
    List<Patient>? items,
    String? query,
    int? page,
    bool? hasMore,
    bool? fromCache,
    bool? isLoadingMore,
    bool? isSearching,
  }) {
    return PatientsState(
      items: items ?? this.items,
      query: query ?? this.query,
      page: page ?? this.page,
      hasMore: hasMore ?? this.hasMore,
      fromCache: fromCache ?? this.fromCache,
      isLoadingMore: isLoadingMore ?? this.isLoadingMore,
      isSearching: isSearching ?? this.isSearching,
    );
  }
}

final patientsProvider = AsyncNotifierProvider<PatientsNotifier, PatientsState>(PatientsNotifier.new);

class PatientsNotifier extends AsyncNotifier<PatientsState> {
  String _query = '';

  @override
  Future<PatientsState> build() async {
    ref.watch(sessionKeyProvider);
    _query = '';

    ref.listen(connectivityProvider, (previous, next) {
      if (previous?.value == false && next.value == true && state.value?.fromCache == true) {
        refresh();
      }
    });

    return _loadFirstPage('');
  }

  Future<PatientsState> _loadFirstPage(String query) async {
    final result = await ref.read(patientServiceProvider).list(
          query: query,
          page: 1,
          offline: ref.read(isOfflineProvider),
        );
    return PatientsState(
      items: result.data.items,
      query: query,
      page: result.data.currentPage,
      hasMore: result.data.hasMore,
      fromCache: result.fromCache,
    );
  }

  /// Pull-to-refresh: returns the error if the reload failed.
  Future<Object?> refresh() async {
    try {
      final loaded = await _loadFirstPage(_query);
      state = AsyncData(loaded);
      return null;
    } catch (error, stackTrace) {
      if (state.value == null) {
        state = AsyncError(error, stackTrace);
      }
      return error;
    }
  }

  Future<void> search(String query) async {
    final trimmed = query.trim();
    if (trimmed == _query) {
      return;
    }
    _query = trimmed;
    final previous = state.value;
    if (previous != null) {
      state = AsyncData(previous.copyWith(isSearching: true));
    }

    try {
      final loaded = await _loadFirstPage(trimmed);
      if (_query == trimmed) {
        state = AsyncData(loaded);
      }
    } catch (error, stackTrace) {
      if (_query == trimmed) {
        state = previous == null
            ? AsyncError(error, stackTrace)
            : AsyncData(previous.copyWith(isSearching: false));
      }
    }
  }

  Future<void> loadMore() async {
    final current = state.value;
    if (current == null || !current.hasMore || current.isLoadingMore || current.fromCache) {
      return;
    }
    state = AsyncData(current.copyWith(isLoadingMore: true));

    try {
      final result = await ref.read(patientServiceProvider).list(
            query: current.query,
            page: current.page + 1,
            offline: false,
          );
      state = AsyncData(
        current.copyWith(
          items: [...current.items, ...result.data.items],
          page: result.data.currentPage,
          hasMore: result.data.hasMore,
          isLoadingMore: false,
        ),
      );
    } catch (_) {
      state = AsyncData(current.copyWith(isLoadingMore: false));
    }
  }
}

final patientDetailProvider = FutureProvider.family<PatientDetail, int>((ref, id) {
  ref.watch(sessionKeyProvider);
  return ref.read(patientServiceProvider).detail(id);
});

final patientPrescriptionsProvider = FutureProvider.family<List<Prescription>, int>((ref, id) {
  ref.watch(sessionKeyProvider);
  return ref.read(patientServiceProvider).prescriptions(id);
});
