import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/network/api_client.dart';
import '../core/storage/cache_store.dart';
import '../core/storage/secure_storage.dart';
import '../services/appointment_service.dart';
import '../services/auth_service.dart';
import '../services/dashboard_service.dart';
import '../services/notification_service.dart';
import '../services/patient_service.dart';
import '../services/prescription_service.dart';
import '../services/profile_service.dart';
import 'auth_provider.dart';

final secureStorageProvider = Provider<SecureStorage>((ref) => SecureStorage());

final appPreferencesProvider = Provider<AppPreferences>((ref) => AppPreferences());

final cacheStoreProvider = Provider<CacheStore>((ref) => CacheStore());

final apiClientProvider = Provider<ApiClient>((ref) {
  return ApiClient(
    storage: ref.watch(secureStorageProvider),
    // Read lazily to avoid a provider cycle with the auth notifier.
    onUnauthorized: () => ref.read(authProvider.notifier).handleUnauthorized(),
  );
});

final authServiceProvider = Provider<AuthService>(
  (ref) => AuthService(ref.watch(apiClientProvider), ref.watch(cacheStoreProvider)),
);

final profileServiceProvider = Provider<ProfileService>((ref) => ProfileService(ref.watch(apiClientProvider)));

final dashboardServiceProvider = Provider<DashboardService>(
  (ref) => DashboardService(ref.watch(apiClientProvider), ref.watch(cacheStoreProvider)),
);

final appointmentServiceProvider = Provider<AppointmentService>(
  (ref) => AppointmentService(ref.watch(apiClientProvider), ref.watch(cacheStoreProvider)),
);

final patientServiceProvider = Provider<PatientService>(
  (ref) => PatientService(ref.watch(apiClientProvider), ref.watch(cacheStoreProvider)),
);

final prescriptionServiceProvider = Provider<PrescriptionService>(
  (ref) => PrescriptionService(ref.watch(apiClientProvider)),
);

final notificationServiceProvider = Provider<NotificationService>(
  (ref) => NotificationService(ref.watch(apiClientProvider)),
);
