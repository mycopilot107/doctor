import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:table_calendar/table_calendar.dart';

import '../../providers/appointments_provider.dart';
import 'appointments_screen.dart';

class AppointmentCalendarScreen extends ConsumerStatefulWidget {
  const AppointmentCalendarScreen({super.key});

  @override
  ConsumerState<AppointmentCalendarScreen> createState() => _AppointmentCalendarScreenState();
}

class _AppointmentCalendarScreenState extends ConsumerState<AppointmentCalendarScreen> {
  CalendarFormat _format = CalendarFormat.twoWeeks;
  late DateTime _focusedDay = ref.read(appointmentDateProvider);

  @override
  Widget build(BuildContext context) {
    final selected = ref.watch(appointmentDateProvider);
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Appointment calendar'),
        actions: [
          TextButton(
            onPressed: () {
              final today = dateOnly(DateTime.now());
              ref.read(appointmentDateProvider.notifier).select(today);
              setState(() => _focusedDay = today);
            },
            child: const Text('Today'),
          ),
        ],
      ),
      body: Column(
        children: [
          TableCalendar<void>(
            firstDay: DateTime(2020),
            lastDay: DateTime(2100),
            focusedDay: _focusedDay,
            calendarFormat: _format,
            availableCalendarFormats: const {
              CalendarFormat.month: 'Month',
              CalendarFormat.twoWeeks: '2 weeks',
              CalendarFormat.week: 'Week',
            },
            startingDayOfWeek: StartingDayOfWeek.monday,
            selectedDayPredicate: (day) => isSameDay(day, selected),
            onDaySelected: (day, focused) {
              ref.read(appointmentDateProvider.notifier).select(day);
              setState(() => _focusedDay = focused);
            },
            onFormatChanged: (format) => setState(() => _format = format),
            onPageChanged: (focused) => _focusedDay = focused,
            calendarStyle: CalendarStyle(
              todayDecoration: BoxDecoration(
                color: theme.colorScheme.primary.withValues(alpha: 0.3),
                shape: BoxShape.circle,
              ),
              selectedDecoration: BoxDecoration(color: theme.colorScheme.primary, shape: BoxShape.circle),
            ),
            headerStyle: const HeaderStyle(titleCentered: true),
          ),
          const Divider(height: 1),
          const AppointmentStatusFilter(),
          const Expanded(child: AppointmentsListBody()),
        ],
      ),
    );
  }
}
