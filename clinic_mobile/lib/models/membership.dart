import 'json_utils.dart';

class Membership {
  const Membership({
    required this.clinicId,
    this.clinicName,
    this.roleSlug,
    this.isPrimary = false,
    this.isCurrent = false,
  });

  final int clinicId;
  final String? clinicName;
  final String? roleSlug;
  final bool isPrimary;
  final bool isCurrent;

  factory Membership.fromJson(Map<String, dynamic> json) {
    return Membership(
      clinicId: asInt(json['clinic_id']) ?? 0,
      clinicName: asString(json['clinic_name']),
      roleSlug: asString(json['role_slug']),
      isPrimary: asBool(json['is_primary']),
      isCurrent: asBool(json['is_current']),
    );
  }
}
