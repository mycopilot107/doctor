import 'json_utils.dart';
import 'patient.dart';

class Appointment {
  const Appointment({
    required this.id,
    required this.status,
    this.statusLabel,
    this.patientId,
    this.doctorId,
    this.appointmentDate,
    this.slotTime,
    this.allowedTransitions = const [],
    this.tokenNumber,
    this.notes,
    this.patient,
    this.doctorName,
    this.consultationId,
  });

  final int id;
  final String status;
  final String? statusLabel;
  final int? patientId;
  final int? doctorId;
  final String? appointmentDate;
  final String? slotTime;
  final List<String> allowedTransitions;
  final int? tokenNumber;
  final String? notes;
  final Patient? patient;
  final String? doctorName;
  final int? consultationId;

  bool get isFinal => status == 'completed' || status == 'cancelled';

  bool canTransitionTo(String next) => allowedTransitions.contains(next);

  String get displayStatus => statusLabel ?? status.replaceAll('_', ' ');

  DateTime? get date => appointmentDate == null ? null : DateTime.tryParse(appointmentDate!);

  factory Appointment.fromJson(Map<String, dynamic> json) {
    final patientJson = json['patient'];
    final doctorJson = json['doctor'];
    final consultationJson = json['consultation'];

    return Appointment(
      id: asInt(json['id']) ?? 0,
      status: asString(json['status']) ?? 'scheduled',
      statusLabel: asString(json['status_label']),
      patientId: asInt(json['patient_id']),
      doctorId: asInt(json['doctor_id']),
      appointmentDate: asString(json['appointment_date']),
      slotTime: asString(json['slot_time']),
      allowedTransitions: json['allowed_transitions'] is List
          ? (json['allowed_transitions'] as List).map((e) => '$e').toList()
          : const [],
      tokenNumber: asInt(json['token_number']),
      notes: asString(json['notes']),
      patient: patientJson is Map ? Patient.fromJson(asMap(patientJson)) : null,
      doctorName: doctorJson is Map ? asString(doctorJson['name']) : null,
      consultationId: consultationJson is Map ? asInt(consultationJson['id']) : null,
    );
  }
}
