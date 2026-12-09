import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/session_state.dart';
import '../../l10n/app_localizations.dart';
import '../common/portal_widgets.dart';

class HomeScreen extends ConsumerStatefulWidget {
  const HomeScreen({super.key});

  @override
  ConsumerState<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends ConsumerState<HomeScreen> {
  Map<String, dynamic>? _dashboard;
  bool _loading = false;
  bool _staleOffline = false;
  String? _error;
  int? _loadedStudentId;
  int? _loadedGen;

  Future<void> _load({bool force = false}) async {
    final session = ref.read(sessionProvider);
    final student = session.selectedStudent;
    final inst = session.institute;
    final token = session.token;
    if (student == null || inst == null || token == null) return;

    if (!force &&
        _loadedStudentId == student.id &&
        _loadedGen == session.studentGeneration &&
        _dashboard != null) {
      return;
    }

    final reqGen = session.studentGeneration;
    final reqStudentId = student.id;

    setState(() {
      _loading = true;
      _error = null;
      if (_loadedStudentId != reqStudentId) {
        _dashboard = null; // Discard previous child's data immediately
      }
    });

    try {
      final res = await ref.read(apiClientProvider).get(
            inst.origin,
            '/students/$reqStudentId/dashboard',
            token: token,
          );
      if (!mounted) return;
      final current = ref.read(sessionProvider);
      // Discard late response if child switched while request was in flight
      if (current.studentGeneration != reqGen ||
          current.selectedStudent?.id != reqStudentId) {
        return;
      }
      setState(() {
        _dashboard = res['data'] as Map<String, dynamic>;
        _loading = false;
        _staleOffline = false;
        _loadedStudentId = reqStudentId;
        _loadedGen = reqGen;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (_dashboard != null) {
          _staleOffline = true;
        } else {
          _error = e.toString();
        }
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context)!;
    final session = ref.watch(sessionProvider);

    ref.listen(sessionProvider, (prev, next) {
      if (prev?.selectedStudent?.id != next.selectedStudent?.id ||
          prev?.studentGeneration != next.studentGeneration) {
        _load(force: true);
      }
    });

    if (session.students.isEmpty) {
      return Scaffold(
        appBar: AppBar(title: Text(session.institute?.name ?? l10n.appTitle)),
        body: const UnlinkedStudentCard(),
      );
    }

    if (_loadedStudentId != session.selectedStudent?.id && !_loading && _error == null) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _load());
    }

    final todayStatus =
        (_dashboard?['today_attendance']?['status'] as String?) ?? 'missing';
    final feeSummary = (_dashboard?['fee_summary'] as Map<String, dynamic>?) ?? {};
    final latestResult = _dashboard?['latest_result'] as Map<String, dynamic>?;
    final notices = (_dashboard?['recent_notices'] as List<dynamic>?) ?? [];
    final symbol = session.institute?.currencySymbol ?? '৳';

    return Scaffold(
      appBar: AppBar(
        title: Text(session.institute?.name ?? l10n.homeTab),
      ),
      body: Column(
        children: [
          if (_staleOffline || session.isOffline) const OfflineBanner(),
          const ActiveChildBanner(),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () => _load(force: true),
              child: _loading && _dashboard == null
                  ? const Center(child: CircularProgressIndicator())
                  : _error != null && _dashboard == null
                      ? ListView(
                          children: [
                            const SizedBox(height: 80),
                            Center(child: Text(_error!)),
                            const SizedBox(height: 12),
                            Center(
                              child: FilledButton(
                                onPressed: () => _load(force: true),
                                child: Text(l10n.retryBtn),
                              ),
                            ),
                          ],
                        )
                      : ListView(
                          padding: const EdgeInsets.all(16),
                          children: [
                            Card(
                              child: ListTile(
                                leading: const Icon(Icons.event_available),
                                title: Text(l10n.attendanceTab),
                                subtitle: Text('Today: ${todayStatus.toUpperCase()}'),
                                trailing: const Icon(Icons.chevron_right),
                                onTap: () => context.go('/attendance'),
                              ),
                            ),
                            const SizedBox(height: 12),
                            Card(
                              child: ListTile(
                                leading: const Icon(Icons.receipt_long),
                                title: Text(l10n.feesTitle),
                                subtitle: Text(
                                  '${l10n.totalDue}: $symbol${feeSummary['total_due'] ?? '0.00'} · '
                                  '${l10n.totalPaid}: $symbol${feeSummary['total_paid'] ?? '0.00'}',
                                ),
                                trailing: const Icon(Icons.chevron_right),
                                onTap: () => context.push('/fees'),
                              ),
                            ),
                            const SizedBox(height: 12),
                            if (latestResult != null) ...[
                              Card(
                                child: ListTile(
                                  leading: const Icon(Icons.assessment_outlined),
                                  title: Text(latestResult['exam_name'] as String? ?? l10n.resultsTab),
                                  subtitle: Text(
                                    'Grade ${latestResult['grade']} · GPA ${latestResult['gpa']}',
                                  ),
                                  trailing: const Icon(Icons.chevron_right),
                                  onTap: () => context.go('/results'),
                                ),
                              ),
                              const SizedBox(height: 12),
                            ],
                            Card(
                              child: ListTile(
                                leading: const Icon(Icons.campaign_outlined),
                                title: Text(l10n.noticesTitle),
                                subtitle: Text('${notices.length} recent'),
                                trailing: const Icon(Icons.chevron_right),
                                onTap: () => context.push('/notices'),
                              ),
                            ),
                          ],
                        ),
            ),
          ),
        ],
      ),
    );
  }
}
