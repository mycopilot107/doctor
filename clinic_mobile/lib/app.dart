import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'core/theme/app_theme.dart';
import 'core/widgets/loading_view.dart';
import 'features/auth/clinic_select_screen.dart';
import 'features/auth/login_screen.dart';
import 'features/shell/home_shell.dart';
import 'providers/auth_provider.dart';

final _navigatorKey = GlobalKey<NavigatorState>();

class ClinicApp extends ConsumerWidget {
  const ClinicApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    // When the session ends (logout / 401) drop any screens pushed on top.
    ref.listen(authProvider.select((state) => state.status), (previous, next) {
      if (next == AuthStatus.unauthenticated || next == AuthStatus.needsClinic) {
        _navigatorKey.currentState?.popUntil((route) => route.isFirst);
      }
    });

    final status = ref.watch(authProvider.select((state) => state.status));

    return MaterialApp(
      title: 'Best Clinic System',
      debugShowCheckedModeBanner: false,
      navigatorKey: _navigatorKey,
      theme: AppTheme.light(),
      darkTheme: AppTheme.dark(),
      home: switch (status) {
        AuthStatus.initializing => const Scaffold(body: LoadingView()),
        AuthStatus.unauthenticated => const LoginScreen(),
        AuthStatus.needsClinic => const ClinicSelectScreen(),
        AuthStatus.authenticated => const HomeShell(),
      },
    );
  }
}
