import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../appointments/appointments_screen.dart';
import '../dashboard/doctor_dashboard_screen.dart';
import '../patients/patients_screen.dart';
import '../profile/profile_screen.dart';

/// Index of the selected bottom-navigation tab.
final homeTabProvider = NotifierProvider<HomeTabNotifier, int>(HomeTabNotifier.new);

class HomeTabNotifier extends Notifier<int> {
  @override
  int build() => 0;

  void select(int index) => state = index;
}

class HomeShell extends ConsumerWidget {
  const HomeShell({super.key});

  static const _destinations = [
    (icon: Icons.dashboard_outlined, selected: Icons.dashboard, label: 'Dashboard'),
    (icon: Icons.event_outlined, selected: Icons.event, label: 'Appointments'),
    (icon: Icons.people_outline, selected: Icons.people, label: 'Patients'),
    (icon: Icons.account_circle_outlined, selected: Icons.account_circle, label: 'Profile'),
  ];

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final index = ref.watch(homeTabProvider);
    final isWide = MediaQuery.sizeOf(context).width >= 840;

    final body = IndexedStack(
      index: index,
      children: const [
        DoctorDashboardScreen(),
        AppointmentsScreen(),
        PatientsScreen(),
        ProfileScreen(),
      ],
    );

    void select(int value) => ref.read(homeTabProvider.notifier).select(value);

    if (isWide) {
      return Scaffold(
        body: Row(
          children: [
            NavigationRail(
              selectedIndex: index,
              onDestinationSelected: select,
              labelType: NavigationRailLabelType.all,
              destinations: [
                for (final item in _destinations)
                  NavigationRailDestination(
                    icon: Icon(item.icon),
                    selectedIcon: Icon(item.selected),
                    label: Text(item.label),
                  ),
              ],
            ),
            const VerticalDivider(width: 1),
            Expanded(child: body),
          ],
        ),
      );
    }

    return Scaffold(
      body: body,
      bottomNavigationBar: NavigationBar(
        selectedIndex: index,
        onDestinationSelected: select,
        destinations: [
          for (final item in _destinations)
            NavigationDestination(
              icon: Icon(item.icon),
              selectedIcon: Icon(item.selected),
              label: item.label,
            ),
        ],
      ),
    );
  }
}
