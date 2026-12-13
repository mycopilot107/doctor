import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../models/prescription.dart';
import '../services/prescription_service.dart';
import 'auth_provider.dart';
import 'core_providers.dart';
import 'patients_provider.dart';

class PrescriptionsState {
  const PrescriptionsState({
    this.items = const [],
    this.status,
    this.query = '',
    this.page = 1,
    this.hasMore = false,
    this.isLoadingMore = false,
    this.isSearching = false,
  });

  final List<Prescription> items;
  final String? status;
  final String query;
  final int page;
  final bool hasMore;
  final bool isLoadingMore;
  final bool isSearching;

  PrescriptionsState copyWith({
    List<Prescription>? items,
    int? page,
    bool? hasMore,
    bool? isLoadingMore,
    bool? isSearching,
  }) {
    return PrescriptionsState(
      items: items ?? this.items,
      status: status,
      query: query,
      page: page ?? this.page,
      hasMore: hasMore ?? this.hasMore,
      isLoadingMore: isLoadingMore ?? this.isLoadingMore,
      isSearching: isSearching ?? this.isSearching,
    );
  }
}

final prescriptionsProvider =
    AsyncNotifierProvider<PrescriptionsNotifier, PrescriptionsState>(PrescriptionsNotifier.new);

class PrescriptionsNotifier extends AsyncNotifier<PrescriptionsState> {
  String? _status;
  String _query = '';

  @override
  Future<PrescriptionsState> build() async {
    ref.watch(sessionKeyProvider);
    _status = null;
    _query = '';
    return _loadFirstPage();
  }

  Future<PrescriptionsState> _loadFirstPage() async {
    final result = await ref.read(prescriptionServiceProvider).list(status: _status, query: _query);
    return PrescriptionsState(
      items: result.items,
      status: _status,
      query: _query,
      page: result.currentPage,
      hasMore: result.hasMore,
    );
  }

  Future<Object?> refresh() async {
    try {
      state = AsyncData(await _loadFirstPage());
      return null;
    } catch (error, stackTrace) {
      if (state.value == null) {
        state = AsyncError(error, stackTrace);
      }
      return error;
    }
  }

  Future<void> applyFilters({String? status, String? query}) async {
    final nextStatus = status == '' ? null : (status ?? _status);
    final nextQuery = (query ?? _query).trim();
    if (nextStatus == _status && nextQuery == _query) {
      return;
    }
    _status = nextStatus;
    _query = nextQuery;
    final previous = state.value;
    if (previous != null) {
      state = AsyncData(previous.copyWith(isSearching: true));
    }

    final requestStatus = _status;
    final requestQuery = _query;
    try {
      final loaded = await _loadFirstPage();
      if (requestStatus == _status && requestQuery == _query) {
        state = AsyncData(loaded);
      }
    } catch (error, stackTrace) {
      if (requestStatus == _status && requestQuery == _query) {
        state = previous == null
            ? AsyncError(error, stackTrace)
            : AsyncData(previous.copyWith(isSearching: false));
      }
    }
  }

  Future<void> loadMore() async {
    final current = state.value;
    if (current == null || !current.hasMore || current.isLoadingMore) {
      return;
    }
    state = AsyncData(current.copyWith(isLoadingMore: true));

    try {
      final result = await ref
          .read(prescriptionServiceProvider)
          .list(status: current.status, query: current.query, page: current.page + 1);
      state = AsyncData(
        current.copyWith(
          items: [...current.items, ...result.items],
          page: result.currentPage,
          hasMore: result.hasMore,
          isLoadingMore: false,
        ),
      );
    } catch (_) {
      state = AsyncData(current.copyWith(isLoadingMore: false));
    }
  }

  Future<Prescription> save({
    required PrescriptionDraft draft,
    required bool finalize,
    Prescription? existing,
  }) async {
    final service = ref.read(prescriptionServiceProvider);
    final saved = existing == null
        ? await service.create(draft, finalize: finalize)
        : await service.update(existing.id, draft, finalize: finalize);
    _invalidateRelated(saved);
    return saved;
  }

  Future<Prescription> finalize(Prescription prescription) async {
    final saved = await ref.read(prescriptionServiceProvider).finalize(prescription.id);
    _invalidateRelated(saved);
    return saved;
  }

  void _invalidateRelated(Prescription saved) {
    ref.invalidate(prescriptionDetailProvider(saved.id));
    if (saved.patientId != null) {
      ref.invalidate(patientPrescriptionsProvider(saved.patientId!));
      ref.invalidate(patientDetailProvider(saved.patientId!));
    }
    ref.invalidateSelf();
  }
}

final prescriptionDetailProvider = FutureProvider.family<Prescription, int>((ref, id) {
  ref.watch(sessionKeyProvider);
  return ref.read(prescriptionServiceProvider).get(id);
});
