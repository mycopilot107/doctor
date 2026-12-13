import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/network/api_exception.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/empty_view.dart';
import '../../core/widgets/error_view.dart';
import '../../core/widgets/loading_view.dart';
import '../../core/widgets/page_body.dart';
import '../../core/widgets/status_chip.dart';
import '../../models/prescription.dart';
import '../../providers/prescriptions_provider.dart';
import 'prescription_detail_screen.dart';
import 'prescription_form_screen.dart';

class PrescriptionListScreen extends ConsumerStatefulWidget {
  const PrescriptionListScreen({super.key});

  @override
  ConsumerState<PrescriptionListScreen> createState() => _PrescriptionListScreenState();
}

class _PrescriptionListScreenState extends ConsumerState<PrescriptionListScreen> {
  static const _filters = <(String, String)>[
    ('', 'All'),
    ('draft', 'Draft'),
    ('final', 'Final'),
    ('amended', 'Amended'),
  ];

  final _scrollController = ScrollController();
  final _searchController = TextEditingController();
  Timer? _debounce;

  @override
  void initState() {
    super.initState();
    _scrollController.addListener(() {
      if (_scrollController.hasClients &&
          _scrollController.position.pixels >= _scrollController.position.maxScrollExtent - 200) {
        ref.read(prescriptionsProvider.notifier).loadMore();
      }
    });
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _scrollController.dispose();
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _refresh() async {
    final error = await ref.read(prescriptionsProvider.notifier).refresh();
    if (error != null && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorMessage(error))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final async = ref.watch(prescriptionsProvider);
    final state = async.value;
    final selectedStatus = state?.status ?? '';

    Widget content;
    if (state == null) {
      content = async.hasError
          ? ErrorView(error: async.error!, onRetry: () => ref.invalidate(prescriptionsProvider))
          : const LoadingView();
    } else if (state.items.isEmpty) {
      content = const EmptyView(
        title: 'No prescriptions',
        message: 'Tap "New prescription" to create one.',
        icon: Icons.medication_outlined,
      );
    } else {
      content = ListView.separated(
        controller: _scrollController,
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
        itemCount: state.items.length + (state.isLoadingMore ? 1 : 0),
        separatorBuilder: (_, _) => const SizedBox(height: 8),
        itemBuilder: (context, index) {
          if (index >= state.items.length) {
            return const Padding(
              padding: EdgeInsets.all(16),
              child: Center(child: CircularProgressIndicator()),
            );
          }
          return PageBody(child: PrescriptionTile(prescription: state.items[index]));
        },
      );
    }

    return Scaffold(
      appBar: AppBar(title: const Text('Prescriptions')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => Navigator.of(context).push(
          MaterialPageRoute<void>(builder: (_) => const PrescriptionFormScreen()),
        ),
        icon: const Icon(Icons.add),
        label: const Text('New prescription'),
      ),
      body: Column(
        children: [
          PageBody(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 4),
              child: SearchBar(
                controller: _searchController,
                hintText: 'Search number, patient or UHID',
                leading: const Icon(Icons.search),
                elevation: const WidgetStatePropertyAll(0),
                onChanged: (value) {
                  _debounce?.cancel();
                  _debounce = Timer(const Duration(milliseconds: 400), () {
                    ref.read(prescriptionsProvider.notifier).applyFilters(query: value);
                  });
                },
              ),
            ),
          ),
          SizedBox(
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
                      selected: selectedStatus == filter.$1,
                      onSelected: (_) =>
                          ref.read(prescriptionsProvider.notifier).applyFilters(status: filter.$1),
                    ),
                  ),
              ],
            ),
          ),
          if (state?.isSearching == true) const LinearProgressIndicator(minHeight: 2),
          Expanded(child: RefreshIndicator(onRefresh: _refresh, child: content)),
        ],
      ),
    );
  }
}

class PrescriptionTile extends StatelessWidget {
  const PrescriptionTile({super.key, required this.prescription, this.showPatient = true});

  final Prescription prescription;
  final bool showPatient;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final title = showPatient
        ? (prescription.patient?.name ?? 'Patient #${prescription.patientId}')
        : (prescription.prescriptionNo ?? 'Prescription #${prescription.id}');

    return Card(
      child: ListTile(
        onTap: () => Navigator.of(context).push(
          MaterialPageRoute<void>(
            builder: (_) => PrescriptionDetailScreen(prescriptionId: prescription.id, initial: prescription),
          ),
        ),
        leading: const CircleAvatar(child: Icon(Icons.medication_outlined)),
        title: Text(title),
        subtitle: Text(
          [
            if (showPatient && prescription.prescriptionNo != null) prescription.prescriptionNo!,
            if (prescription.diagnosis != null) prescription.diagnosis!,
            formatDate(prescription.prescribedAt),
          ].join('\n'),
          maxLines: 3,
          overflow: TextOverflow.ellipsis,
          style: theme.textTheme.bodySmall,
        ),
        isThreeLine: true,
        trailing: StatusChip(label: prescription.displayStatus, status: prescription.status),
      ),
    );
  }
}
