import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:share_plus/share_plus.dart';

import '../../core/network/api_exception.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/error_view.dart';
import '../../core/widgets/loading_view.dart';
import '../../core/widgets/page_body.dart';
import '../../core/widgets/section_header.dart';
import '../../core/widgets/status_chip.dart';
import '../../models/prescription.dart';
import '../../providers/core_providers.dart';
import '../../providers/prescriptions_provider.dart';
import 'prescription_form_screen.dart';

class PrescriptionDetailScreen extends ConsumerStatefulWidget {
  const PrescriptionDetailScreen({super.key, required this.prescriptionId, this.initial});

  final int prescriptionId;
  final Prescription? initial;

  @override
  ConsumerState<PrescriptionDetailScreen> createState() => _PrescriptionDetailScreenState();
}

class _PrescriptionDetailScreenState extends ConsumerState<PrescriptionDetailScreen> {
  bool _busy = false;

  Future<void> _run(Future<void> Function() action) async {
    setState(() => _busy = true);
    try {
      await action();
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorMessage(error))));
      }
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  Future<void> _downloadPdf(Prescription prescription) {
    return _run(() async {
      final file = await ref.read(prescriptionServiceProvider).downloadPdf(prescription);
      await SharePlus.instance.share(
        ShareParams(
          files: [XFile(file.path, mimeType: 'application/pdf')],
          subject: prescription.prescriptionNo ?? 'Prescription',
        ),
      );
    });
  }

  Future<void> _shareSummary(Prescription prescription) {
    final buffer = StringBuffer()
      ..writeln('Prescription ${prescription.prescriptionNo ?? '#${prescription.id}'}')
      ..writeln('Date: ${formatDate(prescription.prescribedAt)}');
    if (prescription.doctorName != null) {
      buffer.writeln('Doctor: ${prescription.doctorName}');
    }
    if (prescription.diagnosis != null) {
      buffer.writeln('Diagnosis: ${prescription.diagnosis}');
    }
    buffer.writeln();
    for (final (index, item) in prescription.items.indexed) {
      buffer.writeln(
        '${index + 1}. ${item.medicineName}'
        '${[item.dosage, item.frequency, item.duration, item.foodTimingLabel].where((e) => e != null && e.isNotEmpty).map((e) => ' • $e').join()}',
      );
    }
    if (prescription.followUpDate != null) {
      buffer.writeln('\nFollow-up: ${formatDate(prescription.followUpDate)}');
    }
    return SharePlus.instance.share(ShareParams(text: buffer.toString(), subject: 'Prescription'));
  }

  Future<void> _finalize(Prescription prescription) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) {
        var checked = false;
        return StatefulBuilder(
          builder: (context, setDialogState) => AlertDialog(
            title: const Text('Finalize prescription?'),
            content: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Text('A finalized prescription can no longer be edited.'),
                CheckboxListTile(
                  contentPadding: EdgeInsets.zero,
                  controlAffinity: ListTileControlAffinity.leading,
                  value: checked,
                  onChanged: (value) => setDialogState(() => checked = value ?? false),
                  title: const Text('I confirm this content was entered and approved by the treating doctor.'),
                ),
              ],
            ),
            actions: [
              TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('Cancel')),
              FilledButton(
                onPressed: checked ? () => Navigator.of(context).pop(true) : null,
                child: const Text('Finalize'),
              ),
            ],
          ),
        );
      },
    );

    if (confirmed == true) {
      await _run(() async {
        await ref.read(prescriptionsProvider.notifier).finalize(prescription);
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Prescription finalized')));
        }
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final async = ref.watch(prescriptionDetailProvider(widget.prescriptionId));
    final prescription = async.value;
    final title = prescription?.prescriptionNo ?? widget.initial?.prescriptionNo ?? 'Prescription';

    return Scaffold(
      appBar: AppBar(title: Text(title)),
      body: prescription == null
          ? (async.hasError
              ? ErrorView(
                  error: async.error!,
                  onRetry: () => ref.invalidate(prescriptionDetailProvider(widget.prescriptionId)),
                )
              : const LoadingView())
          : Stack(
              children: [
                _Preview(
                  prescription: prescription,
                  busy: _busy,
                  onDownload: () => _downloadPdf(prescription),
                  onShare: () => _shareSummary(prescription),
                  onEdit: () => Navigator.of(context).push(
                    MaterialPageRoute<void>(builder: (_) => PrescriptionFormScreen(existing: prescription)),
                  ),
                  onFinalize: () => _finalize(prescription),
                ),
                if (_busy) const Positioned.fill(child: ColoredBox(color: Color(0x33000000), child: Center(child: CircularProgressIndicator()))),
              ],
            ),
    );
  }
}

class _Preview extends StatelessWidget {
  const _Preview({
    required this.prescription,
    required this.busy,
    required this.onDownload,
    required this.onShare,
    required this.onEdit,
    required this.onFinalize,
  });

  final Prescription prescription;
  final bool busy;
  final VoidCallback onDownload;
  final VoidCallback onShare;
  final VoidCallback onEdit;
  final VoidCallback onFinalize;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    Widget block(String title, String? text) {
      if (text == null || text.isEmpty) {
        return const SizedBox.shrink();
      }
      return Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title, style: theme.textTheme.labelLarge?.copyWith(color: theme.colorScheme.primary)),
            const SizedBox(height: 2),
            Text(text),
          ],
        ),
      );
    }

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        PageBody(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              prescription.patient?.name ?? 'Patient #${prescription.patientId}',
                              style: theme.textTheme.titleLarge,
                            ),
                          ),
                          StatusChip(label: prescription.displayStatus, status: prescription.status),
                        ],
                      ),
                      if (prescription.patient != null && prescription.patient!.subtitle.isNotEmpty)
                        Text(prescription.patient!.subtitle),
                      const SizedBox(height: 8),
                      Text(
                        [
                          formatDate(prescription.prescribedAt),
                          if (prescription.doctorName != null) 'Dr. ${prescription.doctorName}',
                        ].join(' • '),
                        style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.outline),
                      ),
                      const Divider(height: 24),
                      block('Symptoms', prescription.symptoms),
                      block('Diagnosis', prescription.diagnosis),
                      block('Clinical notes', prescription.clinicalNotes),
                    ],
                  ),
                ),
              ),
              const SectionHeader('Medicines'),
              if (prescription.items.isEmpty)
                const Card(child: Padding(padding: EdgeInsets.all(16), child: Text('No medicines listed')))
              else
                for (final (index, item) in prescription.items.indexed)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Card(
                      child: ListTile(
                        leading: CircleAvatar(
                          radius: 14,
                          child: Text('${index + 1}', style: theme.textTheme.labelMedium),
                        ),
                        title: Text(item.medicineName),
                        subtitle: Text(
                          [
                            [item.dosage, item.frequency, item.duration]
                                .whereType<String>()
                                .join(' • '),
                            if (item.foodTimingLabel.isNotEmpty) item.foodTimingLabel,
                            if (item.instructions != null) item.instructions!,
                          ].where((line) => line.isNotEmpty).join('\n'),
                        ),
                      ),
                    ),
                  ),
              if (prescription.labRecommendations != null ||
                  prescription.followUpDate != null ||
                  prescription.followUpInstructions != null) ...[
                const SectionHeader('Follow-up'),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        block('Lab recommendations', prescription.labRecommendations),
                        block(
                          'Follow-up date',
                          prescription.followUpDate == null ? null : formatDate(prescription.followUpDate),
                        ),
                        block('Follow-up instructions', prescription.followUpInstructions),
                      ],
                    ),
                  ),
                ),
              ],
              if (prescription.doctorSignatureName != null) ...[
                const SizedBox(height: 12),
                Text(
                  'Signed by ${prescription.doctorSignatureName}',
                  textAlign: TextAlign.end,
                  style: theme.textTheme.bodySmall,
                ),
              ],
              const SizedBox(height: 8),
              Text(
                'This system does not generate medical advice. Content is entered by the treating doctor.',
                style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.outline),
              ),
              const SizedBox(height: 16),
              Wrap(
                spacing: 12,
                runSpacing: 12,
                children: [
                  FilledButton.icon(
                    onPressed: busy ? null : onDownload,
                    icon: const Icon(Icons.picture_as_pdf_outlined),
                    label: const Text('Download PDF'),
                  ),
                  OutlinedButton.icon(
                    onPressed: busy ? null : onShare,
                    icon: const Icon(Icons.share_outlined),
                    label: const Text('Share'),
                  ),
                  if (prescription.isDraft && prescription.canEdit)
                    OutlinedButton.icon(
                      onPressed: busy ? null : onEdit,
                      icon: const Icon(Icons.edit_outlined),
                      label: const Text('Edit draft'),
                    ),
                  if (prescription.isDraft && prescription.canFinalize)
                    FilledButton.tonalIcon(
                      onPressed: busy ? null : onFinalize,
                      icon: const Icon(Icons.verified_outlined),
                      label: const Text('Finalize'),
                    ),
                ],
              ),
              const SizedBox(height: 24),
            ],
          ),
        ),
      ],
    );
  }
}
