import 'appointment.dart';
import 'json_utils.dart';

class DashboardSummary {
  const DashboardSummary({
    this.patientsTotal = 0,
    this.todayAppointments = 0,
    this.waitingPatients,
    this.completedConsultationsToday,
    this.upcoming = const [],
    this.todayEarnings,
  });

  final int patientsTotal;
  final int todayAppointments;

  /// Doctor-only figures are null for other roles.
  final int? waitingPatients;
  final int? completedConsultationsToday;
  final List<Appointment> upcoming;
  final double? todayEarnings;

  factory DashboardSummary.fromJson(Map<String, dynamic> json) {
    return DashboardSummary(
      patientsTotal: asInt(json['patients_total']) ?? 0,
      todayAppointments: asInt(json['today_appointments'] ?? json['appointments_today']) ?? 0,
      waitingPatients: asInt(json['waiting_patients']),
      completedConsultationsToday: asInt(json['completed_consultations_today']),
      upcoming: asMapList(json['upcoming']).map(Appointment.fromJson).toList(),
      todayEarnings: asDouble(json['today_earnings']),
    );
  }
}
