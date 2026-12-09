import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'app/router.dart';
import 'app/theme.dart';
import 'core/session_state.dart';
import 'l10n/app_localizations.dart';

void main() {
  runApp(const ProviderScope(child: PoruaApp()));
}

class PoruaApp extends ConsumerStatefulWidget {
  const PoruaApp({super.key});

  @override
  ConsumerState<PoruaApp> createState() => _PoruaAppState();
}

class _PoruaAppState extends ConsumerState<PoruaApp> {
  @override
  void initState() {
    super.initState();
    Future.microtask(() => ref.read(sessionProvider.notifier).bootstrap());
  }

  @override
  Widget build(BuildContext context) {
    final router = ref.watch(routerProvider);
    final locale = ref.watch(sessionProvider.select((s) => s.locale));
    final themeMode = ref.watch(sessionProvider.select((s) => s.themeMode));

    return MaterialApp.router(
      title: 'Porua',
      debugShowCheckedModeBanner: false,
      theme: buildPoruaTheme(),
      darkTheme: buildPoruaDarkTheme(),
      themeMode: themeMode,
      locale: locale,
      supportedLocales: AppLocalizations.supportedLocales,
      localizationsDelegates: AppLocalizations.localizationsDelegates,
      routerConfig: router,
    );
  }
}
