import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/utils/formatters.dart';
import '../../core/widgets/empty_view.dart';
import '../../core/widgets/error_view.dart';
import '../../core/widgets/loading_view.dart';
import '../../core/widgets/page_body.dart';
import '../../core/widgets/status_chip.dart';
import '../../models/patient.dart';
import '../../providers/patients_provider.dart';
import '../prescriptions/prescription_form_screen.dart';
import '../prescriptions/prescription_list_screen.dart';

class PatientDetailScreen extends ConsumerWidget {
  const PatientDetailScreen({super.key, required this.patient});

  final Patient patient;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final detailAsync = ref.watch(patientDetailProvider(patient.id));
    final detail = detailAsync.value;
    final basics = detail?.patient ?? patient;

    Widget tab(Widget Function(PatientDetail detail) builder) {
      if (detail != null) {
        return RefreshIndicator(
          onRefresh: () async => ref.refresh(patientDetailProvider(patient.id).future),
          child: builder(detail),
        );
      }
      if (detailAsync.hasError) {
        return ErrorView(
          error: detailAsync.error!,
          onRetry: () => ref.invalidate(patientDetailProvider(patient.id)),
        );
      }
      return const LoadingView();
    }

    return DefaultTabController(
      length: 6,
      child: Scaffold(
        appBar: AppBar(
          title: Text(basics.name),
          actions: [
            IconButton(
              tooltip: 'New prescription',
              icon: const Icon(Icons.note_add_outlined),
              onPressed: () => Navigator.of(context).push(
                MaterialPageRoute<void>(builder: (_) => PrescriptionFormScreen(patient: basics)),
              ),
            ),
          ],
          bottom: const TabBar(
            isScrollable: true,
            tabAlignment: TabAlignment.start,
            tabs: [
              Tab(text: 'Profile'),
              Tab(text: 'Visits'),
              Tab(text: 'History'),
              Tab(text: 'Allergies'),
              Tab(text: 'Prescriptions'),
              Tab(text: 'Documents'),
            ],
          ),
        ),
        body: TabBarView(
          children: [
            // Profile works from the list data even if the detail call failed.
            _ProfileTab(patient: basics, detail: detail),
            tab((detail) => _VisitsTab(visits: detail.recentVisits)),
            tab((detail) => _HistoryTab(entries: detail.medicalHistories)),
            tab((detail) => _AllergiesTab(allergies: detail.allergies)),
            _PrescriptionsTab(patientId: patient.id),
            tab((detail) => _DocumentsTab(documents: detail.documents)),
          ],
        ),
      ),
    );
  }
}

class _ProfileTab extends StatelessWidget {
  const _ProfileTab({required this.patient, this.detail});

  final Patient patient;
  final PatientDetail? detail;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    Widget row(IconData icon, String label, String? value, {VoidCallback? onTap}) {
      if (value == null || value.isEmpty) {
        return const SizedBox.shrink();
      }
      return ListTile(
        leading: Icon(icon, color: theme.colorScheme.primary),
        title: Text(value),
        subtitle: Text(label),
        onTap: onTap,
      );
    }

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        PageBody(
          child: Card(
            child: Column(
              children: [
                row(Icons.badge_outlined, 'UHID', patient.uhid),
                row(Icons.cake_outlined, 'Age / DOB',
                    [if (patient.age != null) '${patient.age} years', if (patient.dob != null) formatDate(patient.dob)].join(' • ')),
                row(Icons.wc_outlined, 'Gender', patient.gender),
                row(Icons.phone_outlined, 'Mobile', patient.mobile,
                    onTap: patient.mobile == null ? null : () => launchUrl(Uri(scheme: 'tel', path: patient.mobile))),
                row(Icons.email_outlined, 'Email', patient.email),
                row(Icons.home_outlined, 'Address', patient.address),
                row(Icons.bloodtype_outlined, 'Blood group', detail?.bloodGroup),
                row(
                  Icons.contact_emergency_outlined,
                  'Emergency contact',
                  [detail?.emergencyContactName, detail?.emergencyContactMobile]
                      .whereType<String>()
                      .join(' • '),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

class _VisitsTab extends StatelessWidget {
  const _VisitsTab({required this.visits});

  final List<PatientVisit> visits;

  @override
  Widget build(BuildContext context) {
    if (visits.isEmpty) {
      return const EmptyView(title: 'No visits yet', icon: Icons.event_note_outlined);
    }
    return ListView.separated(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(16),
      itemCount: visits.length,
      separatorBuilder: (_, _) => const SizedBox(height: 8),
      itemBuilder: (context, index) {
        final visit = visits[index];
        return PageBody(
          child: Card(
            child: ListTile(
              leading: const Icon(Icons.event_outlined),
              title: Text('${formatDate(visit.appointmentDate)} • ${formatApiTime(visit.slotTime)}'),
              subtitle: Text(visit.doctorName == null ? 'Visit #${visit.id}' : 'Dr. ${visit.doctorName}'),
              trailing: visit.status == null
                  ? null
                  : StatusChip(label: visit.status!.replaceAll('_', ' '), status: visit.status!),
            ),
          ),
        );
      },
    );
  }
}

class _HistoryTab extends StatelessWidget {
  const _HistoryTab({required this.entries});

  final List<MedicalHistoryEntry> entries;

  @override
  Widget build(BuildContext context) {
    if (entries.isEmpty) {
      return const EmptyView(title: 'No medical history recorded', icon: Icons.history_outlined);
    }
    return ListView.separated(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(16),
      itemCount: entries.length,
      separatorBuilder: (_, _) => const SizedBox(height: 8),
      itemBuilder: (context, index) {
        final entry = entries[index];
        return PageBody(
          child: Card(
            child: ListTile(
              leading: const Icon(Icons.healing_outlined),
              title: Text(entry.conditionName),
              subtitle: Text(
                [
                  if (entry.diagnosedOn != null) 'Diagnosed ${formatDate(entry.diagnosedOn)}',
                  if (entry.status != null) entry.status!,
                  if (entry.notes != null) entry.notes!,
                ].join('\n'),
              ),
            ),
          ),
        );
      },
    );
  }
}

class _AllergiesTab extends StatelessWidget {
  const _AllergiesTab({required this.allergies});

  final List<PatientAllergy> allergies;

  @override
  Widget build(BuildContext context) {
    if (allergies.isEmpty) {
      return const EmptyView(title: 'No known allergies', icon: Icons.check_circle_outline);
    }
    final scheme = Theme.of(context).colorScheme;
    return ListView.separated(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(16),
      itemCount: allergies.length,
      separatorBuilder: (_, _) => const SizedBox(height: 8),
      itemBuilder: (context, index) {
        final allergy = allergies[index];
        return PageBody(
          child: Card(
            child: ListTile(
              leading: Icon(Icons.warning_amber_rounded, color: scheme.error),
              title: Text(allergy.allergen),
              subtitle: Text(
                [
                  if (allergy.severity != null) 'Severity: ${allergy.severity}',
                  if (allergy.reaction != null) 'Reaction: ${allergy.reaction}',
                  if (allergy.notes != null) allergy.notes!,
                ].join('\n'),
              ),
            ),
          ),
        );
      },
    );
  }
}

class _PrescriptionsTab extends ConsumerWidget {
  const _PrescriptionsTab({required this.patientId});

  final int patientId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final async = ref.watch(patientPrescriptionsProvider(patientId));

    return async.when(
      loading: () => const LoadingView(),
      error: (error, _) => ErrorView(
        error: error,
        onRetry: () => ref.invalidate(patientPrescriptionsProvider(patientId)),
      ),
      data: (items) => RefreshIndicator(
        onRefresh: () async => ref.refresh(patientPrescriptionsProvider(patientId).future),
        child: items.isEmpty
            ? const EmptyView(title: 'No prescriptions yet', icon: Icons.medication_outlined)
            : ListView.separated(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.all(16),
                itemCount: items.length,
                separatorBuilder: (_, _) => const SizedBox(height: 8),
                itemBuilder: (context, index) => PageBody(
                  child: PrescriptionTile(prescription: items[index], showPatient: false),
                ),
              ),
      ),
    );
  }
}

class _DocumentsTab extends StatelessWidget {
  const _DocumentsTab({required this.documents});

  final List<PatientDocument> documents;

  @override
  Widget build(BuildContext context) {
    if (documents.isEmpty) {
      return const EmptyView(title: 'No documents', icon: Icons.folder_open_outlined);
    }
    return ListView.separated(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(16),
      itemCount: documents.length + 1,
      separatorBuilder: (_, _) => const SizedBox(height: 8),
      itemBuilder: (context, index) {
        if (index == 0) {
          return Text(
            'Document files are managed on the web app. Only details are shown here.',
            style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Theme.of(context).colorScheme.outline),
          );
        }
        final document = documents[index - 1];
        return PageBody(
          child: Card(
            child: ListTile(
              leading: const Icon(Icons.description_outlined),
              title: Text(document.title),
              subtitle: Text(
                [
                  if (document.documentType != null) document.documentType!,
                  formatDate(document.createdAt),
                ].join(' • '),
              ),
            ),
          ),
        );
      },
    );
  }
}
