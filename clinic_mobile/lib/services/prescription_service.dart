import 'dart:io';

import 'package:path_provider/path_provider.dart';

import '../core/network/api_client.dart';
import '../models/json_utils.dart';
import '../models/page_result.dart';
import '../models/prescription.dart';

/// Content typed by the treating doctor. The app never generates or suggests
/// medical content.
class PrescriptionDraft {
  const PrescriptionDraft({
    this.patientId,
    this.symptoms,
    this.diagnosis,
    this.clinicalNotes,
    this.labRecommendations,
    this.followUpDate,
    this.followUpInstructions,
    this.items = const [],
  });

  final int? patientId;
  final String? symptoms;
  final String? diagnosis;
  final String? clinicalNotes;
  final String? labRecommendations;
  final String? followUpDate;
  final String? followUpInstructions;
  final List<PrescriptionItem> items;

  Map<String, dynamic> toJson({required bool finalize, required bool includePatient}) {
    String? clean(String? value) => (value == null || value.trim().isEmpty) ? null : value.trim();

    return {
      if (includePatient) 'patient_id': patientId,
      'symptoms': clean(symptoms),
      'diagnosis': clean(diagnosis),
      'clinical_notes': clean(clinicalNotes),
      'lab_recommendations': clean(labRecommendations),
      'follow_up_date': clean(followUpDate),
      'follow_up_instructions': clean(followUpInstructions),
      'items': items.map((item) => item.toJson()).toList(),
      'action': finalize ? 'finalize' : 'draft',
      if (finalize) 'doctor_confirms_content': true,
    };
  }
}

class PrescriptionService {
  PrescriptionService(this._api);

  static const pageSize = 20;

  final ApiClient _api;

  Future<PageResult<Prescription>> list({String? status, String query = '', int page = 1}) async {
    final body = await _api.get('/prescriptions', query: {
      'status': status,
      'q': query,
      'page': page,
      'per_page': pageSize,
    });
    return PageResult.parse(body, Prescription.fromJson);
  }

  Future<Prescription> get(int id) async {
    final body = await _api.get('/prescriptions/$id');
    return Prescription.fromJson(unwrapData(body));
  }

  Future<Prescription> create(PrescriptionDraft draft, {required bool finalize}) async {
    final body = await _api.post('/prescriptions', draft.toJson(finalize: finalize, includePatient: true));
    return Prescription.fromJson(unwrapData(body));
  }

  Future<Prescription> update(int id, PrescriptionDraft draft, {required bool finalize}) async {
    final body = await _api.put('/prescriptions/$id', draft.toJson(finalize: finalize, includePatient: false));
    return Prescription.fromJson(unwrapData(body));
  }

  Future<Prescription> finalize(int id) async {
    final body = await _api.post('/prescriptions/$id/finalize', {'doctor_confirms_content': true});
    return Prescription.fromJson(unwrapData(body));
  }

  /// Downloads the PDF into the temp directory (not cached long-term).
  Future<File> downloadPdf(Prescription prescription) async {
    final bytes = await _api.getBytes('/prescriptions/${prescription.id}/pdf');
    final dir = await getTemporaryDirectory();
    final name = (prescription.prescriptionNo ?? 'prescription_${prescription.id}')
        .replaceAll(RegExp(r'[^a-zA-Z0-9_\-]'), '_');
    final file = File('${dir.path}/$name.pdf');
    await file.writeAsBytes(bytes, flush: true);
    return file;
  }
}
