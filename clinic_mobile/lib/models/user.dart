import 'clinic.dart';
import 'doctor_profile.dart';
import 'json_utils.dart';
import 'membership.dart';

class User {
  const User({
    required this.id,
    required this.name,
    this.email,
    this.mobile,
    this.role = '',
    this.roleLabel,
    this.isActive = true,
    this.clinicId,
    this.clinic,
    this.permissions = const [],
    this.doctorProfile,
    this.memberships = const [],
  });

  final int id;
  final String name;
  final String? email;
  final String? mobile;
  final String role;
  final String? roleLabel;
  final bool isActive;
  final int? clinicId;
  final Clinic? clinic;
  final List<String> permissions;
  final DoctorProfile? doctorProfile;
  final List<Membership> memberships;

  bool get isDoctor => role == 'doctor';

  bool get hasMultipleClinics => memberships.length > 1;

  factory User.fromJson(Map<String, dynamic> json) {
    final clinicJson = json['clinic'];
    final doctorJson = json['doctor_profile'];

    return User(
      id: asInt(json['id']) ?? 0,
      name: asString(json['name']) ?? '',
      email: asString(json['email']),
      mobile: asString(json['mobile']),
      role: asString(json['role']) ?? '',
      roleLabel: asString(json['role_label']),
      isActive: asBool(json['is_active'], fallback: true),
      clinicId: asInt(json['clinic_id']),
      clinic: clinicJson is Map ? Clinic.fromJson(asMap(clinicJson)) : null,
      permissions: (json['permissions'] is List)
          ? (json['permissions'] as List).map((e) => '$e').toList()
          : const [],
      doctorProfile: doctorJson is Map ? DoctorProfile.fromJson(asMap(doctorJson)) : null,
      memberships: asMapList(json['memberships']).map(Membership.fromJson).toList(),
    );
  }
}
