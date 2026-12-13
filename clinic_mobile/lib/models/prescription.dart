import 'json_utils.dart';
import 'patient.dart';

const Map<String, String> foodTimingLabels = {
  'before_food': 'Before food',
  'after_food': 'After food',
  'with_food': 'With food',
  'anytime': 'Anytime',
};

class PrescriptionItem {
  const PrescriptionItem({
    this.id,
    required this.medicineName,
    this.dosage,
    this.frequency,
    this.duration,
    this.foodTiming,
    this.instructions,
  });

  final int? id;
  final String medicineName;
  final String? dosage;
  final String? frequency;
  final String? duration;
  final String? foodTiming;
  final String? instructions;

  String get foodTimingLabel => foodTimingLabels[foodTiming] ?? '';

  factory PrescriptionItem.fromJson(Map<String, dynamic> json) {
    return PrescriptionItem(
      id: asInt(json['id']),
      medicineName: asString(json['medicine_name']) ?? '',
      dosage: asString(json['dosage']),
      frequency: asString(json['frequency']),
      duration: asString(json['duration']),
      foodTiming: asString(json['food_timing']),
      instructions: asString(json['instructions']),
    );
  }

  Map<String, dynamic> toJson() => {
        'medicine_name': medicineName,
        'dosage': dosage,
        'frequency': frequency,
        'duration': duration,
        'food_timing': foodTiming,
        'instructions': instructions,
      };
}

class Prescription {
  const Prescription({
    required this.id,
    required this.status,
    this.statusLabel,
    this.prescriptionNo,
    this.patientId,
    this.patient,
    this.doctorName,
    this.diagnosis,
    this.prescribedAt,
    this.finalizedAt,
    this.symptoms,
    this.clinicalNotes,
    this.labRecommendations,
    this.followUpDate,
    this.followUpInstructions,
    this.doctorSignatureName,
    this.canEdit = false,
    this.canFinalize = false,
    this.items = const [],
  });

  final int id;
  final String status;
  final String? statusLabel;
  final String? prescriptionNo;
  final int? patientId;
  final Patient? patient;
  final String? doctorName;
  final String? diagnosis;
  final String? prescribedAt;
  final String? finalizedAt;
  final String? symptoms;
  final String? clinicalNotes;
  final String? labRecommendations;
  final String? followUpDate;
  final String? followUpInstructions;
  final String? doctorSignatureName;
  final bool canEdit;
  final bool canFinalize;
  final List<PrescriptionItem> items;

  bool get isDraft => status == 'draft';

  String get displayStatus => statusLabel ?? status;

  factory Prescription.fromJson(Map<String, dynamic> json) {
    final patientJson = json['patient'];

    return Prescription(
      id: asInt(json['id']) ?? 0,
      status: asString(json['status']) ?? 'draft',
      statusLabel: asString(json['status_label']),
      prescriptionNo: asString(json['prescription_no']),
      patientId: asInt(json['patient_id']),
      patient: patientJson is Map ? Patient.fromJson(asMap(patientJson)) : null,
      doctorName: asString(json['doctor_name']),
      diagnosis: asString(json['diagnosis']),
      prescribedAt: asString(json['prescribed_at']),
      finalizedAt: asString(json['finalized_at']),
      symptoms: asString(json['symptoms']),
      clinicalNotes: asString(json['clinical_notes']),
      labRecommendations: asString(json['lab_recommendations']),
      followUpDate: asString(json['follow_up_date']),
      followUpInstructions: asString(json['follow_up_instructions']),
      doctorSignatureName: asString(json['doctor_signature_name']),
      canEdit: asBool(json['can_edit']),
      canFinalize: asBool(json['can_finalize']),
      items: asMapList(json['items']).map(PrescriptionItem.fromJson).toList(),
    );
  }
}
