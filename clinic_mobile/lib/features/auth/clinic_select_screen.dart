import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/widgets/page_body.dart';
import '../../providers/auth_provider.dart';

/// Shown after login when the user belongs to several clinics, and reachable
/// from Profile to switch clinic.
class ClinicSelectScreen extends ConsumerStatefulWidget {
  const ClinicSelectScreen({super.key, this.isSwitching = false});

  /// True when opened from Profile (shows a back button and pops on success).
  final bool isSwitching;

  @override
  ConsumerState<ClinicSelectScreen> createState() => _ClinicSelectScreenState();
}

class _ClinicSelectScreenState extends ConsumerState<ClinicSelectScreen> {
  int? _busyClinicId;
  String? _error;

  Future<void> _select(int clinicId) async {
    setState(() {
      _busyClinicId = clinicId;
      _error = null;
    });

    final error = await ref.read(authProvider.notifier).selectClinic(clinicId);
    if (!mounted) {
      return;
    }

    if (error != null) {
      setState(() {
        _busyClinicId = null;
        _error = error;
      });
    } else if (widget.isSwitching) {
      Navigator.of(context).pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final user = ref.watch(authProvider.select((state) => state.user));
    final memberships = user?.memberships ?? const [];

    return Scaffold(
      appBar: AppBar(
        title: const Text('Choose clinic'),
        automaticallyImplyLeading: widget.isSwitching,
        actions: [
          if (!widget.isSwitching)
            TextButton(
              onPressed: () => ref.read(authProvider.notifier).logout(),
              child: const Text('Sign out'),
            ),
        ],
      ),
      body: SafeArea(
        child: PageBody(
          maxWidth: 520,
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              Text('Select the clinic you want to work in.', style: theme.textTheme.bodyLarge),
              const SizedBox(height: 16),
              if (_error != null)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: Text(_error!, style: TextStyle(color: theme.colorScheme.error)),
                ),
              for (final membership in memberships)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: Card(
                    child: ListTile(
                      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                      leading: CircleAvatar(
                        backgroundColor: theme.colorScheme.primaryContainer,
                        child: Icon(Icons.local_hospital_outlined, color: theme.colorScheme.onPrimaryContainer),
                      ),
                      title: Text(membership.clinicName ?? 'Clinic #${membership.clinicId}'),
                      subtitle: Text(
                        [
                          if (membership.roleSlug != null) membership.roleSlug!.replaceAll('_', ' '),
                          if (membership.isPrimary) 'primary',
                        ].join(' • '),
                      ),
                      trailing: _busyClinicId == membership.clinicId
                          ? const SizedBox(width: 24, height: 24, child: CircularProgressIndicator(strokeWidth: 2))
                          : (widget.isSwitching && membership.isCurrent)
                              ? Icon(Icons.check_circle, color: theme.colorScheme.primary)
                              : const Icon(Icons.chevron_right),
                      enabled: _busyClinicId == null,
                      onTap: () => _select(membership.clinicId),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
