import 'json_utils.dart';

class DoctorProfile {
  const DoctorProfile({
    required this.id,
    this.specialization,
    this.qualification,
    this.registrationNo,
    this.consultationFee,
    this.slotDurationMinutes,
  });

  final int id;
  final String? specialization;
  final String? qualification;
  final String? registrationNo;
  final double? consultationFee;
  final int? slotDurationMinutes;

  factory DoctorProfile.fromJson(Map<String, dynamic> json) {
    return DoctorProfile(
      id: asInt(json['id']) ?? 0,
      specialization: asString(json['specialization']),
      qualification: asString(json['qualification']),
      registrationNo: asString(json['registration_no']),
      consultationFee: asDouble(json['consultation_fee']),
      slotDurationMinutes: asInt(json['slot_duration_minutes']),
    );
  }
}
