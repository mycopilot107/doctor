import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/network/api_exception.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/confirm_dialog.dart';
import '../../core/widgets/page_body.dart';
import '../../core/widgets/section_header.dart';
import '../../core/widgets/status_chip.dart';
import '../../models/appointment.dart';
import '../../providers/appointments_provider.dart';
import '../patients/patient_detail_screen.dart';
import '../prescriptions/prescription_form_screen.dart';

class AppointmentDetailScreen extends ConsumerStatefulWidget {
  const AppointmentDetailScreen({super.key, required this.appointment});

  final Appointment appointment;

  @override
  ConsumerState<AppointmentDetailScreen> createState() => _AppointmentDetailScreenState();
}

class _AppointmentDetailScreenState extends ConsumerState<AppointmentDetailScreen> {
  bool _busy = false;

  Future<void> _run(Future<void> Function() action, String successMessage) async {
    setState(() => _busy = true);
    try {
      await action();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(successMessage)));
      }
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

  Future<void> _transition(Appointment appointment, String status, String successMessage) {
    return _run(
      () async {
        await ref.read(appointmentsProvider.notifier).changeStatus(appointment.id, status);
      },
      successMessage,
    );
  }

  Future<void> _cancel(Appointment appointment) async {
    final confirmed = await showConfirmDialog(
      context,
      title: 'Cancel appointment?',
      message: 'This appointment will be marked as cancelled.',
      confirmLabel: 'Cancel appointment',
      cancelLabel: 'Keep',
      destructive: true,
    );
    if (confirmed) {
      await _transition(appointment, 'cancelled', 'Appointment cancelled');
    }
  }

  Future<void> _reschedule(Appointment appointment) async {
    final choice = await showDialog<_RescheduleChoice>(
      context: context,
      builder: (_) => _RescheduleDialog(initialDate: appointment.date, initialTime: appointment.slotTime),
    );
    if (choice == null) {
      return;
    }
    await _run(
      () async {
        await ref
            .read(appointmentsProvider.notifier)
            .reschedule(appointment.id, date: choice.date, time: choice.time);
      },
      'Appointment rescheduled',
    );
  }

  @override
  Widget build(BuildContext context) {
    final detail = ref.watch(appointmentDetailProvider(widget.appointment.id));
    final appointment = detail.value ?? widget.appointment;
    final theme = Theme.of(context);
    final patient = appointment.patient;

    final actions = <Widget>[
      if (appointment.canTransitionTo('confirmed'))
        FilledButton.icon(
          onPressed: _busy ? null : () => _transition(appointment, 'confirmed', 'Appointment confirmed'),
          icon: const Icon(Icons.verified_outlined),
          label: const Text('Confirm'),
        ),
      if (appointment.canTransitionTo('checked_in'))
        FilledButton.icon(
          onPressed: _busy ? null : () => _transition(appointment, 'checked_in', 'Marked as arrived'),
          icon: const Icon(Icons.how_to_reg_outlined),
          label: const Text('Arrived'),
        ),
      if (appointment.canTransitionTo('in_consult'))
        FilledButton.icon(
          onPressed: _busy ? null : () => _transition(appointment, 'in_consult', 'Consultation started'),
          icon: const Icon(Icons.play_arrow_outlined),
          label: const Text('Start'),
        ),
      if (appointment.canTransitionTo('completed'))
        FilledButton.icon(
          onPressed: _busy ? null : () => _transition(appointment, 'completed', 'Consultation completed'),
          icon: const Icon(Icons.task_alt),
          label: const Text('Complete'),
        ),
      if (!appointment.isFinal)
        OutlinedButton.icon(
          onPressed: _busy ? null : () => _reschedule(appointment),
          icon: const Icon(Icons.edit_calendar_outlined),
          label: const Text('Reschedule'),
        ),
      if (appointment.canTransitionTo('cancelled'))
        OutlinedButton.icon(
          style: OutlinedButton.styleFrom(foregroundColor: theme.colorScheme.error),
          onPressed: _busy ? null : () => _cancel(appointment),
          icon: const Icon(Icons.cancel_outlined),
          label: const Text('Cancel'),
        ),
    ];

    return Scaffold(
      appBar: AppBar(title: Text('Appointment${appointment.tokenNumber != null ? ' #${appointment.tokenNumber}' : ''}')),
      body: Stack(
        children: [
          ListView(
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
                                    describeWhen(appointment),
                                    style: theme.textTheme.titleMedium,
                                  ),
                                ),
                                StatusChip(label: appointment.displayStatus, status: appointment.status),
                              ],
                            ),
                            if (appointment.doctorName != null) ...[
                              const SizedBox(height: 8),
                              _InfoRow(icon: Icons.medical_services_outlined, text: 'Dr. ${appointment.doctorName}'),
                            ],
                            if (appointment.notes != null) ...[
                              const SizedBox(height: 8),
                              _InfoRow(icon: Icons.notes_outlined, text: appointment.notes!),
                            ],
                          ],
                        ),
                      ),
                    ),
                    const SectionHeader('Patient'),
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: patient == null
                            ? Text('Patient #${appointment.patientId}')
                            : Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(patient.name, style: theme.textTheme.titleMedium),
                                  if (patient.subtitle.isNotEmpty) ...[
                                    const SizedBox(height: 4),
                                    Text(patient.subtitle),
                                  ],
                                  if (patient.mobile != null) ...[
                                    const SizedBox(height: 8),
                                    _InfoRow(
                                      icon: Icons.phone_outlined,
                                      text: patient.mobile!,
                                      onTap: () => launchUrl(Uri(scheme: 'tel', path: patient.mobile)),
                                    ),
                                  ],
                                  const SizedBox(height: 8),
                                  Wrap(
                                    spacing: 8,
                                    children: [
                                      TextButton.icon(
                                        onPressed: () => Navigator.of(context).push(
                                          MaterialPageRoute<void>(
                                            builder: (_) => PatientDetailScreen(patient: patient),
                                          ),
                                        ),
                                        icon: const Icon(Icons.person_search_outlined),
                                        label: const Text('Patient record'),
                                      ),
                                      TextButton.icon(
                                        onPressed: () => Navigator.of(context).push(
                                          MaterialPageRoute<void>(
                                            builder: (_) => PrescriptionFormScreen(patient: patient),
                                          ),
                                        ),
                                        icon: const Icon(Icons.note_add_outlined),
                                        label: const Text('Write prescription'),
                                      ),
                                    ],
                                  ),
                                ],
                              ),
                      ),
                    ),
                    if (actions.isNotEmpty) ...[
                      const SectionHeader('Actions'),
                      Wrap(spacing: 12, runSpacing: 12, children: actions),
                    ],
                  ],
                ),
              ),
            ],
          ),
          if (_busy) const Positioned.fill(child: ColoredBox(color: Color(0x33000000), child: Center(child: CircularProgressIndicator()))),
        ],
      ),
    );
  }

  String describeWhen(Appointment appointment) =>
      '${formatDate(appointment.appointmentDate)} • ${formatApiTime(appointment.slotTime)}';
}

class _InfoRow extends StatelessWidget {
  const _InfoRow({required this.icon, required this.text, this.onTap});

  final IconData icon;
  final String text;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final row = Row(
      children: [
        Icon(icon, size: 18, color: Theme.of(context).colorScheme.outline),
        const SizedBox(width: 8),
        Expanded(child: Text(text)),
      ],
    );
    return onTap == null ? row : InkWell(onTap: onTap, child: row);
  }
}

class _RescheduleChoice {
  const _RescheduleChoice(this.date, this.time);

  final DateTime date;
  final String? time;
}

class _RescheduleDialog extends StatefulWidget {
  const _RescheduleDialog({this.initialDate, this.initialTime});

  final DateTime? initialDate;
  final String? initialTime;

  @override
  State<_RescheduleDialog> createState() => _RescheduleDialogState();
}

class _RescheduleDialogState extends State<_RescheduleDialog> {
  late DateTime _date = _initialDate();
  TimeOfDay? _time;

  @override
  void initState() {
    super.initState();
    final parts = widget.initialTime?.split(':');
    if (parts != null && parts.length >= 2) {
      final hour = int.tryParse(parts[0]);
      final minute = int.tryParse(parts[1]);
      if (hour != null && minute != null) {
        _time = TimeOfDay(hour: hour, minute: minute);
      }
    }
  }

  DateTime _initialDate() {
    final today = dateOnly(DateTime.now());
    final initial = widget.initialDate;
    return (initial == null || initial.isBefore(today)) ? today : initial;
  }

  String? get _timeValue {
    final time = _time;
    if (time == null) {
      return null;
    }
    return '${time.hour.toString().padLeft(2, '0')}:${time.minute.toString().padLeft(2, '0')}';
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Reschedule'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          ListTile(
            contentPadding: EdgeInsets.zero,
            leading: const Icon(Icons.calendar_today_outlined),
            title: Text(formatDate(formatApiDate(_date))),
            subtitle: const Text('Date'),
            onTap: () async {
              final picked = await showDatePicker(
                context: context,
                initialDate: _date,
                firstDate: dateOnly(DateTime.now()),
                lastDate: DateTime(2100),
              );
              if (picked != null) {
                setState(() => _date = picked);
              }
            },
          ),
          ListTile(
            contentPadding: EdgeInsets.zero,
            leading: const Icon(Icons.schedule_outlined),
            title: Text(_time == null ? 'No specific time' : _time!.format(context)),
            subtitle: const Text('Time'),
            trailing: _time == null
                ? null
                : IconButton(
                    tooltip: 'Clear time',
                    icon: const Icon(Icons.close),
                    onPressed: () => setState(() => _time = null),
                  ),
            onTap: () async {
              final picked = await showTimePicker(
                context: context,
                initialTime: _time ?? const TimeOfDay(hour: 9, minute: 0),
              );
              if (picked != null) {
                setState(() => _time = picked);
              }
            },
          ),
        ],
      ),
      actions: [
        TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Close')),
        FilledButton(
          onPressed: () => Navigator.of(context).pop(_RescheduleChoice(_date, _timeValue)),
          child: const Text('Reschedule'),
        ),
      ],
    );
  }
}
