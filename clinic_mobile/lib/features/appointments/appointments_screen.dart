import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../core/network/api_exception.dart';
import '../../core/widgets/empty_view.dart';
import '../../core/widgets/error_view.dart';
import '../../core/widgets/loading_view.dart';
import '../../core/widgets/offline_banner.dart';
import '../../core/widgets/page_body.dart';
import '../../core/widgets/status_chip.dart';
import '../../models/appointment.dart';
import '../../providers/appointments_provider.dart';
import 'appointment_calendar_screen.dart';
import 'appointment_detail_screen.dart';

class AppointmentsScreen extends ConsumerWidget {
  const AppointmentsScreen({super.key});

  Future<void> _pickDate(BuildContext context, WidgetRef ref) async {
    final current = ref.read(appointmentDateProvider);
    final picked = await showDatePicker(
      context: context,
      initialDate: current,
      firstDate: DateTime(2020),
      lastDate: DateTime(2100),
    );
    if (picked != null) {
      ref.read(appointmentDateProvider.notifier).select(picked);
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final date = ref.watch(appointmentDateProvider);
    final notifier = ref.read(appointmentDateProvider.notifier);
    final isToday = date == dateOnly(DateTime.now());

    return Scaffold(
      appBar: AppBar(
        title: const Text('Appointments'),
        actions: [
          IconButton(
            tooltip: 'Calendar',
            icon: const Icon(Icons.calendar_month_outlined),
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute<void>(builder: (_) => const AppointmentCalendarScreen()),
            ),
          ),
        ],
      ),
      body: Column(
        children: [
          PageBody(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(8, 0, 8, 0),
              child: Row(
                children: [
                  IconButton(
                    tooltip: 'Previous day',
                    icon: const Icon(Icons.chevron_left),
                    onPressed: () => notifier.select(date.subtract(const Duration(days: 1))),
                  ),
                  Expanded(
                    child: TextButton(
                      onPressed: () => _pickDate(context, ref),
                      child: Text(
                        '${isToday ? 'Today • ' : ''}${DateFormat('EEE, dd MMM yyyy').format(date)}',
                        style: Theme.of(context).textTheme.titleMedium,
                      ),
                    ),
                  ),
                  IconButton(
                    tooltip: 'Next day',
                    icon: const Icon(Icons.chevron_right),
                    onPressed: () => notifier.select(date.add(const Duration(days: 1))),
                  ),
                ],
              ),
            ),
          ),
          const AppointmentStatusFilter(),
          const Expanded(child: AppointmentsListBody()),
        ],
      ),
    );
  }
}

class AppointmentStatusFilter extends ConsumerWidget {
  const AppointmentStatusFilter({super.key});

  static const _filters = <(String?, String)>[
    (null, 'All'),
    ('scheduled', 'Scheduled'),
    ('checked_in', 'Checked in'),
    ('in_consult', 'In consult'),
    ('completed', 'Completed'),
    ('cancelled', 'Cancelled'),
  ];

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final selected = ref.watch(appointmentStatusFilterProvider);

    return SizedBox(
      height: 48,
      child: ListView(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: 12),
        children: [
          for (final filter in _filters)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 6),
              child: ChoiceChip(
                label: Text(filter.$2),
                selected: selected == filter.$1,
                onSelected: (_) => ref.read(appointmentStatusFilterProvider.notifier).select(filter.$1),
              ),
            ),
        ],
      ),
    );
  }
}

/// Appointment list for the selected day (shared by list and calendar views).
class AppointmentsListBody extends ConsumerWidget {
  const AppointmentsListBody({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final async = ref.watch(appointmentsProvider);
    final filter = ref.watch(appointmentStatusFilterProvider);
    final result = async.value;

    Future<void> refresh() async {
      final error = await ref.read(appointmentsProvider.notifier).refresh();
      if (error != null && context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorMessage(error))));
      }
    }

    Widget content;
    if (result == null) {
      content = async.hasError
          ? ErrorView(error: async.error!, onRetry: () => ref.invalidate(appointmentsProvider))
          : const LoadingView();
    } else {
      final items = filter == null
          ? result.data
          : result.data.where((appointment) => appointment.status == filter).toList();

      content = items.isEmpty
          ? const EmptyView(
              title: 'No appointments',
              message: 'Nothing scheduled for this day.',
              icon: Icons.event_busy_outlined,
            )
          : ListView.separated(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
              itemCount: items.length,
              separatorBuilder: (_, _) => const SizedBox(height: 8),
              itemBuilder: (context, index) => PageBody(child: AppointmentTile(appointment: items[index])),
            );
    }

    return Column(
      children: [
        if (result?.fromCache == true) const OfflineBanner(),
        Expanded(
          child: RefreshIndicator(onRefresh: refresh, child: content),
        ),
      ],
    );
  }
}

class AppointmentTile extends StatelessWidget {
  const AppointmentTile({super.key, required this.appointment});

  final Appointment appointment;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final patient = appointment.patient;

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => Navigator.of(context).push(
          MaterialPageRoute<void>(builder: (_) => AppointmentDetailScreen(appointment: appointment)),
        ),
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Row(
            children: [
              Container(
                width: 56,
                padding: const EdgeInsets.symmetric(vertical: 8),
                decoration: BoxDecoration(
                  color: theme.colorScheme.primaryContainer,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Column(
                  children: [
                    Text(
                      appointment.tokenNumber != null ? '#${appointment.tokenNumber}' : '-',
                      style: theme.textTheme.titleMedium?.copyWith(
                        color: theme.colorScheme.onPrimaryContainer,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    Text(
                      appointment.slotTime ?? 'Walk-in',
                      style: theme.textTheme.labelSmall?.copyWith(color: theme.colorScheme.onPrimaryContainer),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      patient?.name ?? 'Patient #${appointment.patientId}',
                      style: theme.textTheme.titleMedium,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                    if (patient != null && patient.subtitle.isNotEmpty)
                      Text(
                        patient.subtitle,
                        style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.outline),
                      ),
                    const SizedBox(height: 6),
                    StatusChip(label: appointment.displayStatus, status: appointment.status),
                  ],
                ),
              ),
              const Icon(Icons.chevron_right),
            ],
          ),
        ),
      ),
    );
  }
}
