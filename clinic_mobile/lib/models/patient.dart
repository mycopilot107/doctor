import 'json_utils.dart';
import 'prescription.dart';

class Patient {
  const Patient({
    required this.id,
    required this.name,
    this.uhid,
    this.mobile,
    this.email,
    this.dob,
    this.age,
    this.gender,
    this.address,
  });

  final int id;
  final String name;
  final String? uhid;
  final String? mobile;
  final String? email;
  final String? dob;
  final int? age;
  final String? gender;
  final String? address;

  String get subtitle {
    final parts = <String>[
      ?uhid,
      if (age != null) '${age}y',
      ?gender,
    ];
    return parts.join(' • ');
  }

  factory Patient.fromJson(Map<String, dynamic> json) {
    return Patient(
      id: asInt(json['id']) ?? 0,
      name: asString(json['name']) ?? 'Unknown',
      uhid: asString(json['uhid']),
      mobile: asString(json['mobile']),
      email: asString(json['email']),
      dob: asString(json['dob']),
      age: asInt(json['age']),
      gender: asString(json['gender']),
      address: asString(json['address']),
    );
  }
}

class MedicalHistoryEntry {
  const MedicalHistoryEntry({
    required this.id,
    required this.conditionName,
    this.status,
    this.diagnosedOn,
    this.notes,
  });

  final int id;
  final String conditionName;
  final String? status;
  final String? diagnosedOn;
  final String? notes;

  factory MedicalHistoryEntry.fromJson(Map<String, dynamic> json) {
    return MedicalHistoryEntry(
      id: asInt(json['id']) ?? 0,
      conditionName: asString(json['condition_name']) ?? '-',
      status: asString(json['status']),
      diagnosedOn: asString(json['diagnosed_on']),
      notes: asString(json['notes']),
    );
  }
}

class PatientAllergy {
  const PatientAllergy({
    required this.id,
    required this.allergen,
    this.severity,
    this.reaction,
    this.notes,
  });

  final int id;
  final String allergen;
  final String? severity;
  final String? reaction;
  final String? notes;

  factory PatientAllergy.fromJson(Map<String, dynamic> json) {
    return PatientAllergy(
      id: asInt(json['id']) ?? 0,
      allergen: asString(json['allergen']) ?? '-',
      severity: asString(json['severity']),
      reaction: asString(json['reaction']),
      notes: asString(json['notes']),
    );
  }
}

class PatientVisit {
  const PatientVisit({
    required this.id,
    this.appointmentDate,
    this.slotTime,
    this.status,
    this.tokenNumber,
    this.doctorName,
  });

  final int id;
  final String? appointmentDate;
  final String? slotTime;
  final String? status;
  final int? tokenNumber;
  final String? doctorName;

  factory PatientVisit.fromJson(Map<String, dynamic> json) {
    return PatientVisit(
      id: asInt(json['id']) ?? 0,
      appointmentDate: asString(json['appointment_date']),
      slotTime: asString(json['slot_time']),
      status: asString(json['status']),
      tokenNumber: asInt(json['token_number']),
      doctorName: asString(json['doctor_name']),
    );
  }
}

/// Document metadata only; binaries are never downloaded or cached.
class PatientDocument {
  const PatientDocument({required this.id, required this.title, this.documentType, this.createdAt});

  final int id;
  final String title;
  final String? documentType;
  final String? createdAt;

  factory PatientDocument.fromJson(Map<String, dynamic> json) {
    return PatientDocument(
      id: asInt(json['id']) ?? 0,
      title: asString(json['title']) ?? 'Document',
      documentType: asString(json['document_type']),
      createdAt: asString(json['created_at']),
    );
  }
}

class PatientDetail {
  const PatientDetail({
    required this.patient,
    this.bloodGroup,
    this.emergencyContactName,
    this.emergencyContactMobile,
    this.medicalHistories = const [],
    this.allergies = const [],
    this.recentVisits = const [],
    this.recentPrescriptions = const [],
    this.documents = const [],
  });

  final Patient patient;
  final String? bloodGroup;
  final String? emergencyContactName;
  final String? emergencyContactMobile;
  final List<MedicalHistoryEntry> medicalHistories;
  final List<PatientAllergy> allergies;
  final List<PatientVisit> recentVisits;
  final List<Prescription> recentPrescriptions;
  final List<PatientDocument> documents;

  factory PatientDetail.fromJson(Map<String, dynamic> json) {
    return PatientDetail(
      patient: Patient.fromJson(json),
      bloodGroup: asString(json['blood_group']),
      emergencyContactName: asString(json['emergency_contact_name']),
      emergencyContactMobile: asString(json['emergency_contact_mobile']),
      medicalHistories: asMapList(json['medical_histories']).map(MedicalHistoryEntry.fromJson).toList(),
      allergies: asMapList(json['allergies']).map(PatientAllergy.fromJson).toList(),
      recentVisits: asMapList(json['recent_appointments']).map(PatientVisit.fromJson).toList(),
      recentPrescriptions: asMapList(_listData(json['recent_prescriptions'])).map(Prescription.fromJson).toList(),
      documents: asMapList(json['documents']).map(PatientDocument.fromJson).toList(),
    );
  }

  static dynamic _listData(dynamic raw) => raw is Map ? raw['data'] : raw;
}
