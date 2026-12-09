import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/session_state.dart';
import '../features/attendance/attendance_screen.dart';
import '../features/auth/login_screen.dart';
import '../features/fees/fees_screen.dart';
import '../features/home/home_screen.dart';
import '../features/institution/institution_select_screen.dart';
import '../features/more/calendar_and_library_screens.dart';
import '../features/notifications/notifications_screen.dart';
import '../features/notices/notices_screen.dart';
import '../features/results/results_screen.dart';
import '../features/settings/settings_screen.dart';
import '../l10n/app_localizations.dart';

final routerProvider = Provider<GoRouter>((ref) {
  final session = ref.watch(sessionProvider);

  return GoRouter(
    initialLocation: '/home',
    redirect: (context, state) {
      if (!session.initialized) return '/splash';
      if (!session.hasInstitution) return '/institution';
      if (!session.isAuthenticated) {
        return state.matchedLocation == '/login' ? null : '/login';
      }
      if (state.matchedLocation == '/splash' ||
          state.matchedLocation == '/institution' ||
          state.matchedLocation == '/login') {
        return '/home';
      }
      return null;
    },
    routes: [
      GoRoute(
        path: '/splash',
        builder: (context, state) => const Scaffold(
          body: Center(child: CircularProgressIndicator()),
        ),
      ),
      GoRoute(
        path: '/institution',
        builder: (context, state) => const InstitutionSelectScreen(),
      ),
      GoRoute(
        path: '/login',
        builder: (context, state) => const LoginScreen(),
      ),
      ShellRoute(
        builder: (context, state, child) => _PortalShell(child: child),
        routes: [
          GoRoute(
            path: '/home',
            builder: (context, state) => const HomeScreen(),
          ),
          GoRoute(
            path: '/attendance',
            builder: (context, state) => const AttendanceScreen(),
          ),
          GoRoute(
            path: '/results',
            builder: (context, state) => const ResultsScreen(),
          ),
          GoRoute(
            path: '/more',
            builder: (context, state) => const SettingsScreen(),
          ),
        ],
      ),
      GoRoute(
        path: '/results/:resultId',
        builder: (context, state) {
          final id = int.tryParse(state.pathParameters['resultId'] ?? '') ?? 0;
          return ResultDetailScreen(resultId: id);
        },
      ),
      GoRoute(
        path: '/fees',
        builder: (context, state) => const FeesScreen(),
      ),
      GoRoute(
        path: '/fees/:feeId/receipt',
        builder: (context, state) {
          final id = int.tryParse(state.pathParameters['feeId'] ?? '') ?? 0;
          return ReceiptDetailScreen(feeId: id);
        },
      ),
      GoRoute(
        path: '/notices',
        builder: (context, state) => const NoticesScreen(),
      ),
      GoRoute(
        path: '/notices/:noticeId',
        builder: (context, state) {
          final id = int.tryParse(state.pathParameters['noticeId'] ?? '') ?? 0;
          return NoticeDetailScreen(noticeId: id);
        },
      ),
      GoRoute(
        path: '/calendar',
        builder: (context, state) => const CalendarScreen(),
      ),
      GoRoute(
        path: '/library',
        builder: (context, state) => const LibraryScreen(),
      ),
      GoRoute(
        path: '/profile',
        builder: (context, state) => const StudentProfileScreen(),
      ),
      GoRoute(
        path: '/notifications',
        builder: (context, state) => const NotificationsScreen(),
      ),
    ],
  );
});

class _PortalShell extends StatelessWidget {
  const _PortalShell({required this.child});

  final Widget child;

  int _indexForLocation(String location) {
    if (location.startsWith('/attendance')) return 1;
    if (location.startsWith('/results')) return 2;
    if (location.startsWith('/more')) return 3;
    return 0;
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context)!;
    final location = GoRouterState.of(context).matchedLocation;
    final index = _indexForLocation(location);

    return Scaffold(
      body: child,
      bottomNavigationBar: NavigationBar(
        selectedIndex: index,
        onDestinationSelected: (i) {
          switch (i) {
            case 0:
              context.go('/home');
            case 1:
              context.go('/attendance');
            case 2:
              context.go('/results');
            case 3:
              context.go('/more');
          }
        },
        destinations: [
          NavigationDestination(
            icon: const Icon(Icons.home_outlined),
            selectedIcon: const Icon(Icons.home),
            label: l10n.homeTab,
          ),
          NavigationDestination(
            icon: const Icon(Icons.event_available_outlined),
            selectedIcon: const Icon(Icons.event_available),
            label: l10n.attendanceTab,
          ),
          NavigationDestination(
            icon: const Icon(Icons.assessment_outlined),
            selectedIcon: const Icon(Icons.assessment),
            label: l10n.resultsTab,
          ),
          NavigationDestination(
            icon: const Icon(Icons.menu),
            label: l10n.moreTab,
          ),
        ],
      ),
    );
  }
}
