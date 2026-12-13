import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/network/api_exception.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/empty_view.dart';
import '../../core/widgets/page_body.dart';
import '../../core/widgets/section_header.dart';
import '../../models/patient.dart';
import '../../models/prescription.dart';
import '../../providers/appointments_provider.dart';
import '../../providers/core_providers.dart';
import '../../providers/prescriptions_provider.dart';
import '../../services/prescription_service.dart';
import 'prescription_detail_screen.dart';

const _disclaimer = 'This system does not generate medical advice. '
    'All clinical content must be entered and approved by the treating doctor.';

/// Create a prescription, or edit an existing draft when [existing] is given.
class PrescriptionFormScreen extends ConsumerStatefulWidget {
  const PrescriptionFormScreen({super.key, this.patient, this.existing});

  final Patient? patient;
  final Prescription? existing;

  @override
  ConsumerState<PrescriptionFormScreen> createState() => _PrescriptionFormScreenState();
}

class _ItemControllers {
  _ItemControllers([PrescriptionItem? item])
      : name = TextEditingController(text: item?.medicineName),
        dosage = TextEditingController(text: item?.dosage),
        frequency = TextEditingController(text: item?.frequency),
        duration = TextEditingController(text: item?.duration),
        instructions = TextEditingController(text: item?.instructions),
        foodTiming = item?.foodTiming;

  final TextEditingController name;
  final TextEditingController dosage;
  final TextEditingController frequency;
  final TextEditingController duration;
  final TextEditingController instructions;
  String? foodTiming;

  bool get isBlank =>
      name.text.trim().isEmpty &&
      dosage.text.trim().isEmpty &&
      frequency.text.trim().isEmpty &&
      duration.text.trim().isEmpty &&
      instructions.text.trim().isEmpty &&
      foodTiming == null;

  PrescriptionItem toItem() => PrescriptionItem(
        medicineName: name.text.trim(),
        dosage: _clean(dosage.text),
        frequency: _clean(frequency.text),
        duration: _clean(duration.text),
        foodTiming: foodTiming,
        instructions: _clean(instructions.text),
      );

  static String? _clean(String value) => value.trim().isEmpty ? null : value.trim();

  void dispose() {
    name.dispose();
    dosage.dispose();
    frequency.dispose();
    duration.dispose();
    instructions.dispose();
  }
}

class _PrescriptionFormScreenState extends ConsumerState<PrescriptionFormScreen> {
  final _formKey = GlobalKey<FormState>();
  final _symptoms = TextEditingController();
  final _diagnosis = TextEditingController();
  final _clinicalNotes = TextEditingController();
  final _labRecommendations = TextEditingController();
  final _followUpInstructions = TextEditingController();
  final List<_ItemControllers> _items = [];

  Patient? _patient;
  DateTime? _followUpDate;
  bool _doctorConfirms = false;
  bool _busy = false;
  String? _patientError;
  String? _error;

  bool get _isEditing => widget.existing != null;

  @override
  void initState() {
    super.initState();
    final existing = widget.existing;
    _patient = existing?.patient ?? widget.patient;

    if (existing != null) {
      _symptoms.text = existing.symptoms ?? '';
      _diagnosis.text = existing.diagnosis ?? '';
      _clinicalNotes.text = existing.clinicalNotes ?? '';
      _labRecommendations.text = existing.labRecommendations ?? '';
      _followUpInstructions.text = existing.followUpInstructions ?? '';
      _followUpDate = existing.followUpDate == null ? null : DateTime.tryParse(existing.followUpDate!);
      _items.addAll(existing.items.map(_ItemControllers.new));
    }
    if (_items.isEmpty) {
      _items.add(_ItemControllers());
    }
  }

  @override
  void dispose() {
    _symptoms.dispose();
    _diagnosis.dispose();
    _clinicalNotes.dispose();
    _labRecommendations.dispose();
    _followUpInstructions.dispose();
    for (final item in _items) {
      item.dispose();
    }
    super.dispose();
  }

  Future<void> _pickPatient() async {
    final picked = await showModalBottomSheet<Patient>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (_) => const _PatientPicker(),
    );
    if (picked != null) {
      setState(() {
        _patient = picked;
        _patientError = null;
      });
    }
  }

  Future<void> _pickFollowUpDate() async {
    final today = dateOnly(DateTime.now());
    final picked = await showDatePicker(
      context: context,
      initialDate: (_followUpDate != null && !_followUpDate!.isBefore(today)) ? _followUpDate! : today,
      firstDate: today,
      lastDate: DateTime(2100),
    );
    if (picked != null) {
      setState(() => _followUpDate = picked);
    }
  }

  Future<void> _save({required bool finalize}) async {
    setState(() => _error = null);

    final formValid = _formKey.currentState!.validate();
    final patientValid = _patient != null;
    setState(() => _patientError = patientValid ? null : 'Select a patient');

    final filledItems = _items.where((item) => !item.isBlank).toList();
    if (filledItems.isEmpty) {
      setState(() => _error = 'Add at least one medicine.');
      return;
    }
    if (!formValid || !patientValid) {
      return;
    }
    if (finalize && !_doctorConfirms) {
      setState(() => _error = 'Confirm that you are the treating doctor and approve this content to finalize.');
      return;
    }

    final draft = PrescriptionDraft(
      patientId: _patient!.id,
      symptoms: _symptoms.text,
      diagnosis: _diagnosis.text,
      clinicalNotes: _clinicalNotes.text,
      labRecommendations: _labRecommendations.text,
      followUpDate: _followUpDate == null ? null : formatApiDate(_followUpDate!),
      followUpInstructions: _followUpInstructions.text,
      items: filledItems.map((item) => item.toItem()).toList(),
    );

    setState(() => _busy = true);
    try {
      final saved = await ref
          .read(prescriptionsProvider.notifier)
          .save(draft: draft, finalize: finalize, existing: widget.existing);
      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(finalize ? 'Prescription finalized' : 'Draft saved')),
      );
      if (_isEditing) {
        Navigator.of(context).pop();
      } else {
        Navigator.of(context).pushReplacement(
          MaterialPageRoute<void>(builder: (_) => PrescriptionDetailScreen(prescriptionId: saved.id)),
        );
      }
    } catch (error) {
      if (mounted) {
        setState(() {
          _busy = false;
          _error = errorMessage(error);
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(_isEditing ? 'Edit prescription' : 'New prescription')),
      body: SafeArea(
        child: Form(
          key: _formKey,
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              PageBody(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Card(
                      color: theme.colorScheme.secondaryContainer,
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Icon(Icons.info_outline, color: theme.colorScheme.onSecondaryContainer),
                            const SizedBox(width: 12),
                            Expanded(
                              child: Text(
                                _disclaimer,
                                style: TextStyle(color: theme.colorScheme.onSecondaryContainer),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                    const SectionHeader('Patient'),
                    Card(
                      child: ListTile(
                        leading: const Icon(Icons.person_outline),
                        title: Text(_patient?.name ?? 'Select patient'),
                        subtitle: _patientError != null
                            ? Text(_patientError!, style: TextStyle(color: theme.colorScheme.error))
                            : (_patient == null || _patient!.subtitle.isEmpty ? null : Text(_patient!.subtitle)),
                        trailing: _isEditing ? null : const Icon(Icons.search),
                        onTap: _isEditing || _busy ? null : _pickPatient,
                      ),
                    ),
                    const SectionHeader('Clinical details'),
                    _field(_symptoms, 'Symptoms', maxLines: 3, maxLength: 5000),
                    _field(_diagnosis, 'Diagnosis', maxLines: 2, maxLength: 5000),
                    _field(_clinicalNotes, 'Clinical notes', maxLines: 4, maxLength: 10000),
                    SectionHeader(
                      'Medicines',
                      trailing: TextButton.icon(
                        onPressed: _busy ? null : () => setState(() => _items.add(_ItemControllers())),
                        icon: const Icon(Icons.add),
                        label: const Text('Add'),
                      ),
                    ),
                    for (final (index, item) in _items.indexed)
                      _MedicineCard(
                        key: ObjectKey(item),
                        index: index,
                        controllers: item,
                        canRemove: _items.length > 1,
                        onFoodTimingChanged: (value) => setState(() => item.foodTiming = value),
                        onRemove: () => setState(() {
                          _items.remove(item);
                          item.dispose();
                        }),
                      ),
                    const SectionHeader('Follow-up'),
                    _field(_labRecommendations, 'Lab recommendations', maxLines: 3, maxLength: 5000),
                    Card(
                      child: ListTile(
                        leading: const Icon(Icons.event_outlined),
                        title: Text(_followUpDate == null ? 'Follow-up date (optional)' : formatDate(formatApiDate(_followUpDate!))),
                        trailing: _followUpDate == null
                            ? const Icon(Icons.edit_calendar_outlined)
                            : IconButton(
                                tooltip: 'Clear date',
                                icon: const Icon(Icons.close),
                                onPressed: () => setState(() => _followUpDate = null),
                              ),
                        onTap: _busy ? null : _pickFollowUpDate,
                      ),
                    ),
                    const SizedBox(height: 12),
                    _field(_followUpInstructions, 'Follow-up instructions', maxLines: 2, maxLength: 2000),
                    const SizedBox(height: 4),
                    CheckboxListTile(
                      value: _doctorConfirms,
                      controlAffinity: ListTileControlAffinity.leading,
                      contentPadding: EdgeInsets.zero,
                      onChanged: _busy ? null : (value) => setState(() => _doctorConfirms = value ?? false),
                      title: const Text(
                        'I am the treating doctor and I confirm this content was entered and approved by me.',
                      ),
                    ),
                    if (_error != null)
                      Padding(
                        padding: const EdgeInsets.symmetric(vertical: 8),
                        child: Text(_error!, style: TextStyle(color: theme.colorScheme.error)),
                      ),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton(
                            onPressed: _busy ? null : () => _save(finalize: false),
                            child: const Text('Save draft'),
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: FilledButton(
                            onPressed: _busy ? null : () => _save(finalize: true),
                            child: _busy
                                ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2))
                                : const Text('Save & finalize'),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 24),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _field(TextEditingController controller, String label, {int maxLines = 1, int? maxLength}) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: TextFormField(
        controller: controller,
        maxLines: maxLines,
        minLines: maxLines > 1 ? 2 : 1,
        maxLength: maxLength,
        textCapitalization: TextCapitalization.sentences,
        decoration: InputDecoration(labelText: label, alignLabelWithHint: true, counterText: ''),
      ),
    );
  }
}

class _MedicineCard extends StatelessWidget {
  const _MedicineCard({
    super.key,
    required this.index,
    required this.controllers,
    required this.canRemove,
    required this.onFoodTimingChanged,
    required this.onRemove,
  });

  final int index;
  final _ItemControllers controllers;
  final bool canRemove;
  final ValueChanged<String?> onFoodTimingChanged;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Card(
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Column(
            children: [
              Row(
                children: [
                  Text('Medicine ${index + 1}', style: theme.textTheme.titleSmall),
                  const Spacer(),
                  if (canRemove)
                    IconButton(
                      tooltip: 'Remove medicine',
                      icon: const Icon(Icons.delete_outline),
                      onPressed: onRemove,
                    ),
                ],
              ),
              TextFormField(
                controller: controllers.name,
                textCapitalization: TextCapitalization.words,
                decoration: const InputDecoration(labelText: 'Medicine name *'),
                validator: (value) {
                  if ((value == null || value.trim().isEmpty) && !controllers.isBlank) {
                    return 'Medicine name is required';
                  }
                  return null;
                },
              ),
              const SizedBox(height: 12),
              Row(
                children: [
                  Expanded(
                    child: TextFormField(
                      controller: controllers.dosage,
                      decoration: const InputDecoration(labelText: 'Dosage'),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: TextFormField(
                      controller: controllers.frequency,
                      decoration: const InputDecoration(labelText: 'Frequency'),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              Row(
                children: [
                  Expanded(
                    child: TextFormField(
                      controller: controllers.duration,
                      decoration: const InputDecoration(labelText: 'Duration'),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: DropdownButtonFormField<String?>(
                      initialValue: controllers.foodTiming,
                      isExpanded: true,
                      decoration: const InputDecoration(labelText: 'Food timing'),
                      items: [
                        const DropdownMenuItem<String?>(value: null, child: Text('—')),
                        for (final entry in foodTimingLabels.entries)
                          DropdownMenuItem<String?>(value: entry.key, child: Text(entry.value)),
                      ],
                      onChanged: onFoodTimingChanged,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: controllers.instructions,
                maxLines: 2,
                minLines: 1,
                decoration: const InputDecoration(labelText: 'Instructions'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _PatientPicker extends ConsumerStatefulWidget {
  const _PatientPicker();

  @override
  ConsumerState<_PatientPicker> createState() => _PatientPickerState();
}

class _PatientPickerState extends ConsumerState<_PatientPicker> {
  final _controller = TextEditingController();
  Timer? _debounce;
  List<Patient> _results = const [];
  bool _loading = true;
  String? _error;
  int _requestId = 0;

  @override
  void initState() {
    super.initState();
    _search('');
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _controller.dispose();
    super.dispose();
  }

  Future<void> _search(String query) async {
    final requestId = ++_requestId;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final result = await ref.read(patientServiceProvider).list(query: query.trim(), offline: false);
      if (mounted && requestId == _requestId) {
        setState(() {
          _results = result.data.items;
          _loading = false;
        });
      }
    } catch (error) {
      if (mounted && requestId == _requestId) {
        setState(() {
          _error = errorMessage(error);
          _loading = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      child: SizedBox(
        height: MediaQuery.sizeOf(context).height * 0.8,
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.all(16),
              child: TextField(
                controller: _controller,
                autofocus: true,
                decoration: const InputDecoration(
                  labelText: 'Search patient by name, mobile or UHID',
                  prefixIcon: Icon(Icons.search),
                ),
                onChanged: (value) {
                  _debounce?.cancel();
                  _debounce = Timer(const Duration(milliseconds: 400), () => _search(value));
                },
              ),
            ),
            Expanded(
              child: _loading
                  ? const Center(child: CircularProgressIndicator())
                  : _error != null
                      ? Center(child: Text(_error!))
                      : _results.isEmpty
                          ? const EmptyView(title: 'No patients found', icon: Icons.person_search_outlined)
                          : ListView.builder(
                              itemCount: _results.length,
                              itemBuilder: (context, index) {
                                final patient = _results[index];
                                return ListTile(
                                  leading: CircleAvatar(child: Text(initials(patient.name))),
                                  title: Text(patient.name),
                                  subtitle: Text(
                                    [if (patient.subtitle.isNotEmpty) patient.subtitle, if (patient.mobile != null) patient.mobile!]
                                        .join(' • '),
                                  ),
                                  onTap: () => Navigator.of(context).pop(patient),
                                );
                              },
                            ),
            ),
          ],
        ),
      ),
    );
  }
}
