import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/utils/formatters.dart';
import '../../core/widgets/confirm_dialog.dart';
import '../../core/widgets/page_body.dart';
import '../../core/widgets/section_header.dart';
import '../../providers/auth_provider.dart';
import '../../providers/notifications_provider.dart';
import '../auth/clinic_select_screen.dart';
import '../notifications/notifications_screen.dart';
import '../prescriptions/prescription_list_screen.dart';
import 'change_password_screen.dart';
import 'doctor_profile_edit_screen.dart';

class ProfileScreen extends ConsumerWidget {
  const ProfileScreen({super.key});

  Future<void> _logout(BuildContext context, WidgetRef ref) async {
    final confirmed = await showConfirmDialog(
      context,
      title: 'Sign out?',
      message: 'Cached data on this device will be removed.',
      confirmLabel: 'Sign out',
      destructive: true,
    );
    if (confirmed) {
      await ref.read(authProvider.notifier).logout();
    }
  }

  void _open(BuildContext context, Widget screen) {
    Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => screen));
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authProvider.select((state) => state.user));
    final unread = ref.watch(unreadNotificationsProvider);
    final theme = Theme.of(context);

    if (user == null) {
      return const SizedBox.shrink();
    }

    final doctor = user.doctorProfile;
    final clinic = user.clinic;
    final fee = doctor?.consultationFee ?? clinic?.defaultConsultationFee;

    return Scaffold(
      appBar: AppBar(title: const Text('Profile')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          PageBody(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Row(
                      children: [
                        CircleAvatar(
                          radius: 32,
                          backgroundColor: theme.colorScheme.primaryContainer,
                          child: Text(
                            initials(user.name),
                            style: theme.textTheme.titleLarge?.copyWith(color: theme.colorScheme.onPrimaryContainer),
                          ),
                        ),
                        const SizedBox(width: 16),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(user.name, style: theme.textTheme.titleLarge),
                              if (user.roleLabel != null) Text(user.roleLabel!),
                              if (user.email != null) Text(user.email!, style: theme.textTheme.bodySmall),
                              if (user.mobile != null) Text(user.mobile!, style: theme.textTheme.bodySmall),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                if (doctor != null) ...[
                  const SectionHeader('Doctor information'),
                  Card(
                    child: Column(
                      children: [
                        _InfoTile(Icons.medical_services_outlined, 'Specialization', doctor.specialization),
                        _InfoTile(Icons.school_outlined, 'Qualification', doctor.qualification),
                        _InfoTile(Icons.badge_outlined, 'Registration no.', doctor.registrationNo),
                        _InfoTile(Icons.payments_outlined, 'Consultation fee', fee == null ? null : formatMoney(fee)),
                        _InfoTile(
                          Icons.timer_outlined,
                          'Slot duration',
                          doctor.slotDurationMinutes == null ? null : '${doctor.slotDurationMinutes} min',
                        ),
                      ],
                    ),
                  ),
                ],
                if (clinic != null) ...[
                  const SectionHeader('Clinic'),
                  Card(
                    child: Column(
                      children: [
                        _InfoTile(Icons.local_hospital_outlined, 'Name', clinic.name),
                        _InfoTile(Icons.phone_outlined, 'Phone', clinic.phone),
                        _InfoTile(Icons.place_outlined, 'Address', clinic.address),
                        if (doctor == null)
                          _InfoTile(
                            Icons.payments_outlined,
                            'Default consultation fee',
                            clinic.defaultConsultationFee == null ? null : formatMoney(clinic.defaultConsultationFee),
                          ),
                      ],
                    ),
                  ),
                  if (clinic.timings.isNotEmpty) ...[
                    const SectionHeader('Timings'),
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 16),
                        child: Column(
                          children: [
                            for (final entry in clinic.timings.entries)
                              Padding(
                                padding: const EdgeInsets.symmetric(vertical: 6),
                                child: Row(
                                  children: [
                                    Expanded(child: Text(weekdayLabel(entry.key))),
                                    Text(entry.value, style: theme.textTheme.bodyMedium),
                                  ],
                                ),
                              ),
                          ],
                        ),
                      ),
                    ),
                  ],
                ],
                const SectionHeader('Manage'),
                Card(
                  child: Column(
                    children: [
                      _ActionTile(
                        icon: Icons.medication_outlined,
                        title: 'Prescriptions',
                        onTap: () => _open(context, const PrescriptionListScreen()),
                      ),
                      _ActionTile(
                        icon: Icons.notifications_outlined,
                        title: 'Notifications',
                        badge: unread,
                        onTap: () => _open(context, const NotificationsScreen()),
                      ),
                      _ActionTile(
                        icon: Icons.edit_outlined,
                        title: user.isDoctor ? 'Edit doctor profile' : 'Edit profile',
                        onTap: () => _open(context, const DoctorProfileEditScreen()),
                      ),
                      _ActionTile(
                        icon: Icons.lock_outline,
                        title: 'Change password',
                        onTap: () => _open(context, const ChangePasswordScreen()),
                      ),
                      if (user.hasMultipleClinics)
                        _ActionTile(
                          icon: Icons.swap_horiz,
                          title: 'Switch clinic',
                          onTap: () => _open(context, const ClinicSelectScreen(isSwitching: true)),
                        ),
                    ],
                  ),
                ),
                const SizedBox(height: 16),
                OutlinedButton.icon(
                  style: OutlinedButton.styleFrom(foregroundColor: theme.colorScheme.error),
                  onPressed: () => _logout(context, ref),
                  icon: const Icon(Icons.logout),
                  label: const Text('Sign out'),
                ),
                const SizedBox(height: 24),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _InfoTile extends StatelessWidget {
  const _InfoTile(this.icon, this.label, this.value);

  final IconData icon;
  final String label;
  final String? value;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      leading: Icon(icon, color: Theme.of(context).colorScheme.primary),
      title: Text(value == null || value!.isEmpty ? '—' : value!),
      subtitle: Text(label),
    );
  }
}

class _ActionTile extends StatelessWidget {
  const _ActionTile({required this.icon, required this.title, required this.onTap, this.badge = 0});

  final IconData icon;
  final String title;
  final VoidCallback onTap;
  final int badge;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      leading: Icon(icon),
      title: Text(title),
      trailing: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (badge > 0) Badge(label: Text('$badge')),
          const SizedBox(width: 8),
          const Icon(Icons.chevron_right),
        ],
      ),
      onTap: onTap,
    );
  }
}