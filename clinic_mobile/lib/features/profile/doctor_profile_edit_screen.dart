import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/network/api_exception.dart';
import '../../core/widgets/page_body.dart';
import '../../providers/auth_provider.dart';
import '../../providers/core_providers.dart';

/// Edits the account name/mobile and, for doctors, the doctor profile.
class DoctorProfileEditScreen extends ConsumerStatefulWidget {
  const DoctorProfileEditScreen({super.key});

  @override
  ConsumerState<DoctorProfileEditScreen> createState() => _DoctorProfileEditScreenState();
}

class _DoctorProfileEditScreenState extends ConsumerState<DoctorProfileEditScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _name;
  late final TextEditingController _mobile;
  late final TextEditingController _specialization;
  late final TextEditingController _qualification;
  late final TextEditingController _registration;
  late final TextEditingController _fee;
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    final user = ref.read(authProvider).user;
    final doctor = user?.doctorProfile;
    _name = TextEditingController(text: user?.name);
    _mobile = TextEditingController(text: user?.mobile);
    _specialization = TextEditingController(text: doctor?.specialization);
    _qualification = TextEditingController(text: doctor?.qualification);
    _registration = TextEditingController(text: doctor?.registrationNo);
    _fee = TextEditingController(
      text: doctor?.consultationFee == null ? '' : doctor!.consultationFee!.toStringAsFixed(2),
    );
  }

  @override
  void dispose() {
    _name.dispose();
    _mobile.dispose();
    _specialization.dispose();
    _qualification.dispose();
    _registration.dispose();
    _fee.dispose();
    super.dispose();
  }

  String? _nullIfEmpty(String value) => value.trim().isEmpty ? null : value.trim();

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) {
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });

    final auth = ref.read(authProvider.notifier);
    final service = ref.read(profileServiceProvider);
    final user = ref.read(authProvider).user;

    try {
      final accountChanged = _name.text.trim() != user?.name || _nullIfEmpty(_mobile.text) != user?.mobile;
      if (accountChanged) {
        auth.updateUser(await service.updateAccount(name: _name.text.trim(), mobile: _mobile.text.trim()));
      }
      if (user?.isDoctor ?? false) {
        auth.updateUser(
          await service.updateDoctorProfile(
            specialization: _nullIfEmpty(_specialization.text),
            qualification: _nullIfEmpty(_qualification.text),
            registrationNo: _nullIfEmpty(_registration.text),
            consultationFee: double.tryParse(_fee.text.trim()),
          ),
        );
      }
      await auth.refreshUser();
      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Profile updated')));
      Navigator.of(context).pop();
    } catch (error) {
      if (mounted) {
        setState(() {
          _busy = false;
          _error = errorMessage(error);
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final isDoctor = ref.watch(authProvider.select((state) => state.user?.isDoctor ?? false));

    return Scaffold(
      appBar: AppBar(title: Text(isDoctor ? 'Edit doctor profile' : 'Edit profile')),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: PageBody(
            maxWidth: 520,
            child: Form(
              key: _formKey,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  TextFormField(
                    controller: _name,
                    textCapitalization: TextCapitalization.words,
                    decoration: const InputDecoration(labelText: 'Full name'),
                    validator: (value) => (value == null || value.trim().isEmpty) ? 'Name is required' : null,
                  ),
                  const SizedBox(height: 16),
                  TextFormField(
                    controller: _mobile,
                    keyboardType: TextInputType.phone,
                    decoration: const InputDecoration(labelText: 'Mobile (optional)'),
                    validator: (value) {
                      final text = value?.trim() ?? '';
                      if (text.isNotEmpty && !RegExp(r'^\+?[0-9\s-]{10,16}$').hasMatch(text)) {
                        return 'Enter a valid mobile number';
                      }
                      return null;
                    },
                  ),
                  if (isDoctor) ...[
                    const SizedBox(height: 16),
                    TextFormField(
                      controller: _specialization,
                      textCapitalization: TextCapitalization.words,
                      decoration: const InputDecoration(labelText: 'Specialization'),
                    ),
                    const SizedBox(height: 16),
                    TextFormField(
                      controller: _qualification,
                      decoration: const InputDecoration(labelText: 'Qualification'),
                    ),
                    const SizedBox(height: 16),
                    TextFormField(
                      controller: _registration,
                      maxLength: 50,
                      decoration: const InputDecoration(labelText: 'Registration number', counterText: ''),
                    ),
                    const SizedBox(height: 16),
                    TextFormField(
                      controller: _fee,
                      keyboardType: const TextInputType.numberWithOptions(decimal: true),
                      decoration: const InputDecoration(labelText: 'Consultation fee', prefixText: '₹ '),
                      validator: (value) {
                        final text = value?.trim() ?? '';
                        if (text.isEmpty) {
                          return null;
                        }
                        final parsed = double.tryParse(text);
                        if (parsed == null || parsed < 0) {
                          return 'Enter a valid amount';
                        }
                        return null;
                      },
                    ),
                  ],
                  const SizedBox(height: 16),
                  if (_error != null)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: Text(_error!, style: TextStyle(color: theme.colorScheme.error)),
                    ),
                  FilledButton(
                    onPressed: _busy ? null : _submit,
                    child: _busy
                        ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2))
                        : const Text('Save changes'),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
