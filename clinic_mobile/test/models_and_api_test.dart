import 'dart:convert';

import 'package:clinic_mobile/core/network/api_client.dart';
import 'package:clinic_mobile/core/network/api_exception.dart';
import 'package:clinic_mobile/core/storage/secure_storage.dart';
import 'package:clinic_mobile/models/appointment.dart';
import 'package:clinic_mobile/models/dashboard_summary.dart';
import 'package:clinic_mobile/models/user.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

class _MemoryStorage extends SecureStorage {
  String? token;

  @override
  Future<String?> readToken() async => token;

  @override
  Future<void> writeToken(String token) async => this.token = token;

  @override
  Future<void> clear() async => token = null;
}

void main() {
  test('User parses memberships and doctor profile', () {
    final user = User.fromJson({
      'id': 1,
      'name': 'Dr Demo',
      'role': 'doctor',
      'clinic_id': 2,
      'clinic': {'id': 2, 'name': 'Demo Clinic', 'timings': {'mon': {'open': '09:00', 'close': '17:00'}}},
      'doctor_profile': {'id': 5, 'consultation_fee': '500.00'},
      'memberships': [
        {'clinic_id': 2, 'clinic_name': 'Demo Clinic', 'is_current': true},
        {'clinic_id': 3, 'clinic_name': 'Other'},
      ],
    });

    expect(user.isDoctor, isTrue);
    expect(user.hasMultipleClinics, isTrue);
    expect(user.doctorProfile?.consultationFee, 500.0);
    expect(user.clinic?.timings['mon'], '09:00 - 17:00');
  });

  test('Dashboard summary handles doctor figures and null earnings', () {
    final summary = DashboardSummary.fromJson({
      'patients_total': 10,
      'today_appointments': 3,
      'waiting_patients': 1,
      'completed_consultations_today': 2,
      'today_earnings': null,
      'upcoming': [
        {'id': 1, 'status': 'scheduled', 'allowed_transitions': ['checked_in', 'cancelled']},
      ],
    });

    expect(summary.todayAppointments, 3);
    expect(summary.todayEarnings, isNull);
    expect(summary.upcoming.single.canTransitionTo('checked_in'), isTrue);
    expect(Appointment.fromJson({'id': 2, 'status': 'completed'}).isFinal, isTrue);
  });

  test('ApiClient sends bearer token and clears it on 401', () async {
    final storage = _MemoryStorage()..token = 'secret-token';
    var unauthorizedCalls = 0;
    String? seenAuth;

    final client = ApiClient(
      storage: storage,
      httpClient: MockClient((request) async {
        seenAuth = request.headers['Authorization'];
        if (request.url.path.endsWith('/expired')) {
          return http.Response(jsonEncode({'message': 'Unauthenticated.'}), 401);
        }
        return http.Response(jsonEncode({'data': {'ok': true}}), 200);
      }),
      onUnauthorized: () async => unauthorizedCalls++,
    );
    await client.loadToken();

    final body = await client.get('/auth/me');
    expect(body['data'], {'ok': true});
    expect(seenAuth, 'Bearer secret-token');

    await expectLater(client.get('/expired'), throwsA(isA<ApiException>()));
    expect(unauthorizedCalls, 1);
    expect(client.hasToken, isFalse);
    expect(storage.token, isNull);
  });

  test('ApiClient surfaces validation errors', () async {
    final client = ApiClient(
      storage: _MemoryStorage(),
      httpClient: MockClient(
        (_) async => http.Response(
          jsonEncode({
            'message': 'Invalid',
            'errors': {
              'items': ['Add at least one medicine.'],
            },
          }),
          422,
        ),
      ),
    );

    try {
      await client.post('/prescriptions', {});
      fail('expected ApiException');
    } on ApiException catch (error) {
      expect(error.statusCode, 422);
      expect(errorMessage(error), 'Add at least one medicine.');
    }
  });
}
