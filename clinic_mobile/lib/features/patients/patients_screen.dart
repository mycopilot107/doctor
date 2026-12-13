import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/network/api_exception.dart';
import '../../core/widgets/empty_view.dart';
import '../../core/widgets/error_view.dart';
import '../../core/widgets/loading_view.dart';
import '../../core/widgets/offline_banner.dart';
import '../../core/widgets/page_body.dart';
import '../../core/utils/formatters.dart';
import '../../models/patient.dart';
import '../../providers/patients_provider.dart';
import 'patient_detail_screen.dart';

class PatientsScreen extends ConsumerStatefulWidget {
  const PatientsScreen({super.key});

  @override
  ConsumerState<PatientsScreen> createState() => _PatientsScreenState();
}

class _PatientsScreenState extends ConsumerState<PatientsScreen> {
  final _searchController = TextEditingController();
  final _scrollController = ScrollController();
  Timer? _debounce;

  @override
  void initState() {
    super.initState();
    _scrollController.addListener(() {
      if (_scrollController.hasClients &&
          _scrollController.position.pixels >= _scrollController.position.maxScrollExtent - 200) {
        ref.read(patientsProvider.notifier).loadMore();
      }
    });
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _searchController.dispose();
    _scrollController.dispose();
    super.dispose();
  }

  void _onChanged(String value) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), () {
      ref.read(patientsProvider.notifier).search(value);
    });
    setState(() {});
  }

  Future<void> _refresh() async {
    final error = await ref.read(patientsProvider.notifier).refresh();
    if (error != null && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(errorMessage(error))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final async = ref.watch(patientsProvider);
    final state = async.value;

    Widget content;
    if (state == null) {
      content = async.hasError
          ? ErrorView(error: async.error!, onRetry: () => ref.invalidate(patientsProvider))
          : const LoadingView();
    } else if (state.items.isEmpty) {
      content = EmptyView(
        title: state.query.isEmpty ? 'No patients yet' : 'No matches',
        message: state.query.isEmpty ? null : 'Try a different name, mobile number or UHID.',
        icon: Icons.people_outline,
      );
    } else {
      content = ListView.separated(
        controller: _scrollController,
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
        itemCount: state.items.length + (state.isLoadingMore ? 1 : 0),
        separatorBuilder: (_, _) => const SizedBox(height: 8),
        itemBuilder: (context, index) {
          if (index >= state.items.length) {
            return const Padding(
              padding: EdgeInsets.all(16),
              child: Center(child: CircularProgressIndicator()),
            );
          }
          return PageBody(child: PatientTile(patient: state.items[index]));
        },
      );
    }

    return Scaffold(
      appBar: AppBar(title: const Text('Patients')),
      body: Column(
        children: [
          PageBody(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
              child: SearchBar(
                controller: _searchController,
                hintText: 'Search name, mobile or UHID',
                leading: const Icon(Icons.search),
                elevation: const WidgetStatePropertyAll(0),
                onChanged: _onChanged,
                trailing: [
                  if (_searchController.text.isNotEmpty)
                    IconButton(
                      tooltip: 'Clear',
                      icon: const Icon(Icons.close),
                      onPressed: () {
                        _searchController.clear();
                        _onChanged('');
                      },
                    ),
                ],
              ),
            ),
          ),
          if (state?.isSearching == true) const LinearProgressIndicator(minHeight: 2),
          if (state?.fromCache == true) const OfflineBanner(),
          Expanded(child: RefreshIndicator(onRefresh: _refresh, child: content)),
        ],
      ),
    );
  }
}

class PatientTile extends StatelessWidget {
  const PatientTile({super.key, required this.patient, this.onTap});

  final Patient patient;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: ListTile(
        onTap: onTap ??
            () => Navigator.of(context).push(
                  MaterialPageRoute<void>(builder: (_) => PatientDetailScreen(patient: patient)),
                ),
        leading: CircleAvatar(child: Text(initials(patient.name))),
        title: Text(patient.name),
        subtitle: Text(
          [
            if (patient.subtitle.isNotEmpty) patient.subtitle,
            if (patient.mobile != null) patient.mobile!,
          ].join('\n'),
        ),
        isThreeLine: patient.subtitle.isNotEmpty && patient.mobile != null,
        trailing: const Icon(Icons.chevron_right),
      ),
    );
  }
}
