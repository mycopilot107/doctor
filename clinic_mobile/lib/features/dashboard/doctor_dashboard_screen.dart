import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/network/api_exception.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/error_view.dart';
import '../../core/widgets/loading_view.dart';
import '../../core/widgets/offline_banner.dart';
import '../../core/widgets/page_body.dart';
import '../../core/widgets/section_header.dart';
import '../../core/widgets/status_chip.dart';
import '../../models/appointment.dart';
import '../../models/dashboard_summary.dart';
import '../../providers/auth_provider.dart';
import '../../providers/dashboard_provider.dart';
import '../../providers/notifications_provider.dart';
import '../appointments/appointment_detail_screen.dart';
import '../notifications/notifications_screen.dart';
import '../prescriptions/prescription_form_screen.dart';
import '../prescriptions/prescription_list_screen.dart';
import '../shell/home_shell.dart';

class DoctorDashboardScreen extends ConsumerWidget {
  const DoctorDashboardScreen({super.key});

  Future<void> _refresh(BuildContext context, WidgetRef ref) async {
    final error = await ref.read(dashboardProvider.notifier).refresh();
    if (error != null && context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorMessage(error))));
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authProvider.select((state) => state.user));
    final dashboard = ref.watch(dashboardProvider);
    final unread = ref.watch(unreadNotificationsProvider);
    final result = dashboard.value;

    return Scaffold(
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(user == null ? 'Dashboard' : 'Hello, ${user.name}'),
            if (user?.clinic != null)
              Text(
                user!.clinic!.name,
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Theme.of(context).colorScheme.outline),
              ),
          ],
        ),
        actions: [
          IconButton(
            tooltip: 'Notifications',
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute<void>(builder: (_) => const NotificationsScreen()),
            ),
            icon: Badge(
              isLabelVisible: unread > 0,
              label: Text('$unread'),
              child: const Icon(Icons.notifications_outlined),
            ),
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => Navigator.of(context).push(
          MaterialPageRoute<void>(builder: (_) => const PrescriptionFormScreen()),
        ),
        icon: const Icon(Icons.note_add_outlined),
        label: const Text('New prescription'),
      ),
      body: Column(
        children: [
          if (result?.fromCache == true) const OfflineBanner(),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () => _refresh(context, ref),
              child: result != null
                  ? _DashboardContent(summary: result.data)
                  : dashboard.hasError
                      ? ErrorView(error: dashboard.error!, onRetry: () => ref.invalidate(dashboardProvider))
                      : const LoadingView(),
            ),
          ),
        ],
      ),
    );
  }
}

class _DashboardContent extends ConsumerWidget {
  const _DashboardContent({required this.summary});

  final DashboardSummary summary;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final cards = <_StatCard>[
      _StatCard(
        icon: Icons.event_available_outlined,
        label: "Today's appointments",
        value: '${summary.todayAppointments}',
        onTap: () => ref.read(homeTabProvider.notifier).select(1),
      ),
      _StatCard(
        icon: Icons.people_outline,
        label: 'Total patients',
        value: '${summary.patientsTotal}',
        onTap: () => ref.read(homeTabProvider.notifier).select(2),
      ),
      if (summary.waitingPatients != null)
        _StatCard(
          icon: Icons.hourglass_top_outlined,
          label: 'Waiting',
          value: '${summary.waitingPatients}',
        ),
      if (summary.completedConsultationsToday != null)
        _StatCard(
          icon: Icons.task_alt_outlined,
          label: 'Completed',
          value: '${summary.completedConsultationsToday}',
        ),
      if (summary.todayEarnings != null)
        _StatCard(
          icon: Icons.payments_outlined,
          label: "Today's earnings",
          value: formatMoney(summary.todayEarnings),
        ),
    ];

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
      children: [
        PageBody(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              LayoutBuilder(
                builder: (context, constraints) {
                  final columns = constraints.maxWidth >= 560 ? 3 : 2;
                  const spacing = 12.0;
                  final width = (constraints.maxWidth - spacing * (columns - 1)) / columns;
                  return Wrap(
                    spacing: spacing,
                    runSpacing: spacing,
                    children: [for (final card in cards) SizedBox(width: width, child: card)],
                  );
                },
              ),
              const SizedBox(height: 8),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: () => Navigator.of(context).push(
                        MaterialPageRoute<void>(builder: (_) => const PrescriptionListScreen()),
                      ),
                      icon: const Icon(Icons.medication_outlined),
                      label: const Text('Prescriptions'),
                    ),
                  ),
                ],
              ),
              const SectionHeader('Upcoming appointments'),
              if (summary.upcoming.isEmpty)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 24),
                  child: Center(child: Text('No upcoming appointments')),
                )
              else
                for (final appointment in summary.upcoming)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: _UpcomingTile(appointment: appointment),
                  ),
            ],
          ),
        ),
      ],
    );
  }
}

class _StatCard extends StatelessWidget {
  const _StatCard({required this.icon, required this.label, required this.value, this.onTap});

  final IconData icon;
  final String label;
  final String value;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(icon, color: theme.colorScheme.primary),
              const SizedBox(height: 12),
              FittedBox(
                fit: BoxFit.scaleDown,
                alignment: Alignment.centerLeft,
                child: Text(
                  value,
                  style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700),
                ),
              ),
              const SizedBox(height: 2),
              Text(label, style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.outline)),
            ],
          ),
        ),
      ),
    );
  }
}

class _UpcomingTile extends StatelessWidget {
  const _UpcomingTile({required this.appointment});

  final Appointment appointment;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: ListTile(
        onTap: () => Navigator.of(context).push(
          MaterialPageRoute<void>(builder: (_) => AppointmentDetailScreen(appointment: appointment)),
        ),
        leading: CircleAvatar(child: Text(initials(appointment.patient?.name ?? '?'))),
        title: Text(appointment.patient?.name ?? 'Patient #${appointment.patientId}'),
        subtitle: Text(
          '${formatDate(appointment.appointmentDate)} • ${formatApiTime(appointment.slotTime)}'
          '${appointment.tokenNumber != null ? ' • Token ${appointment.tokenNumber}' : ''}',
        ),
        trailing: StatusChip(label: appointment.displayStatus, status: appointment.status),
      ),
    );
  }
}