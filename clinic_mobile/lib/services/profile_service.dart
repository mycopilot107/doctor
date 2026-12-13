import '../core/network/api_client.dart';
import '../models/user.dart';
import '../models/json_utils.dart';

class ProfileService {
  ProfileService(this._api);

  final ApiClient _api;

  Future<User> updateAccount({required String name, String? mobile}) async {
    final body = await _api.put('/auth/profile', {
      'name': name,
      'mobile': (mobile == null || mobile.isEmpty) ? null : mobile,
    });
    return User.fromJson(unwrapData(body));
  }

  Future<User> updateDoctorProfile({
    String? specialization,
    String? qualification,
    String? registrationNo,
    double? consultationFee,
  }) async {
    final body = await _api.put('/doctor-profile', {
      'specialization': specialization,
      'qualification': qualification,
      'registration_no': registrationNo,
      'consultation_fee': consultationFee,
    });
    return User.fromJson(unwrapData(body));
  }

  Future<void> changePassword({
    required String currentPassword,
    required String newPassword,
    bool revokeOtherSessions = false,
  }) async {
    await _api.put('/auth/password', {
      'current_password': currentPassword,
      'password': newPassword,
      'password_confirmation': newPassword,
      'revoke_other_tokens': revokeOtherSessions,
    });
  }
}
