import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/storage/cache_store.dart';
import '../models/dashboard_summary.dart';
import 'auth_provider.dart';
import 'connectivity_provider.dart';
import 'core_providers.dart';

final dashboardProvider =
    AsyncNotifierProvider<DashboardNotifier, CachedResult<DashboardSummary>>(DashboardNotifier.new);

class DashboardNotifier extends AsyncNotifier<CachedResult<DashboardSummary>> {
  @override
  Future<CachedResult<DashboardSummary>> build() async {
    ref.watch(sessionKeyProvider);

    // Refresh automatically when connectivity returns while showing cached data.
    ref.listen(connectivityProvider, (previous, next) {
      if (previous?.value == false && next.value == true && state.value?.fromCache == true) {
        refresh();
      }
    });

    return _load();
  }

  Future<CachedResult<DashboardSummary>> _load() {
    return ref.read(dashboardServiceProvider).fetch(offline: ref.read(isOfflineProvider));
  }

  /// Returns the error (if any) so the UI can show a snackbar while keeping
  /// the data it already has.
  Future<Object?> refresh() async {
    try {
      state = AsyncData(await _load());
      return null;
    } catch (error, stackTrace) {
      if (state.value == null) {
        state = AsyncError(error, stackTrace);
      }
      return error;
    }
  }
}
