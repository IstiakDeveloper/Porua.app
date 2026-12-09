import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../app/theme.dart';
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
        _dashboard = null;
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

  String _formatTime(String? iso) {
    if (iso == null || iso.isEmpty) return '--:--';
    final dt = DateTime.tryParse(iso)?.toLocal();
    if (dt == null) return '--:--';
    final hour = dt.hour % 12 == 0 ? 12 : dt.hour % 12;
    final min = dt.minute.toString().padLeft(2, '0');
    final ampm = dt.hour >= 12 ? 'PM' : 'AM';
    return '$hour:$min $ampm';
  }

  Color _statusColor(String status) {
    switch (status) {
      case 'present':
        return PoruaColors.success;
      case 'absent':
        return PoruaColors.danger;
      case 'late':
      case 'half_day':
        return PoruaColors.warning;
      case 'holiday':
        return PoruaColors.info;
      default:
        return Colors.blueGrey;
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

    if (_loadedStudentId != session.selectedStudent?.id &&
        !_loading &&
        _error == null) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _load());
    }

    final todayAtt =
        (_dashboard?['today_attendance'] as Map<String, dynamic>?) ?? {};
    final todayStatus = (todayAtt['status'] as String?) ?? 'missing';
    final feeSummary =
        (_dashboard?['fee_summary'] as Map<String, dynamic>?) ?? {};
    final latestResult = _dashboard?['latest_result'] as Map<String, dynamic>?;
    final notices = (_dashboard?['recent_notices'] as List<dynamic>?) ?? [];
    final symbol = session.institute?.currencySymbol ?? '৳';
    final totalDue = double.tryParse('${feeSummary['total_due'] ?? 0}') ?? 0.0;

    return Scaffold(
      appBar: AppBar(
        title: Row(
          children: [
            Image.asset('assets/images/icon.png', height: 28),
            const SizedBox(width: 10),
            Expanded(
              child: Text(
                session.institute?.name ?? l10n.homeTab,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontWeight: FontWeight.w700),
              ),
            ),
          ],
        ),
        actions: [
          IconButton(
            tooltip: l10n.noticesTitle,
            onPressed: () => context.push('/notices'),
            icon: const Icon(Icons.notifications_outlined),
          ),
        ],
      ),
      body: Column(
        children: [
          if (_staleOffline || session.isOffline) const OfflineBanner(),
          const ActiveChildBanner(),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () => _load(force: true),
              child: _loading && _dashboard == null
                  ? const SkeletonList(count: 5)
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
                            // Today's Attendance Hero Card
                            Container(
                              padding: const EdgeInsets.all(16),
                              decoration: BoxDecoration(
                                gradient: const LinearGradient(
                                  colors: [
                                    PoruaColors.royalBlue,
                                    Color(0xFF2B59F5),
                                  ],
                                ),
                                borderRadius: BorderRadius.circular(18),
                              ),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    mainAxisAlignment:
                                        MainAxisAlignment.spaceBetween,
                                    children: [
                                      Text(
                                        l10n.attendanceTab,
                                        style: const TextStyle(
                                          color: Colors.white70,
                                          fontWeight: FontWeight.w500,
                                        ),
                                      ),
                                      Container(
                                        padding: const EdgeInsets.symmetric(
                                          horizontal: 10,
                                          vertical: 4,
                                        ),
                                        decoration: BoxDecoration(
                                          color: _statusColor(todayStatus),
                                          borderRadius:
                                              BorderRadius.circular(20),
                                        ),
                                        child: Text(
                                          todayStatus.toUpperCase(),
                                          style: const TextStyle(
                                            color: Colors.white,
                                            fontSize: 12,
                                            fontWeight: FontWeight.w700,
                                          ),
                                        ),
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 12),
                                  Row(
                                    children: [
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment:
                                              CrossAxisAlignment.start,
                                          children: [
                                            const Text(
                                              'IN TIME',
                                              style: TextStyle(
                                                color: Colors.white70,
                                                fontSize: 11,
                                              ),
                                            ),
                                            Text(
                                              _formatTime(
                                                todayAtt['in_time'] as String?,
                                              ),
                                              style: const TextStyle(
                                                color: Colors.white,
                                                fontSize: 18,
                                                fontWeight: FontWeight.bold,
                                              ),
                                            ),
                                          ],
                                        ),
                                      ),
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment:
                                              CrossAxisAlignment.start,
                                          children: [
                                            const Text(
                                              'OUT TIME',
                                              style: TextStyle(
                                                color: Colors.white70,
                                                fontSize: 11,
                                              ),
                                            ),
                                            Text(
                                              _formatTime(
                                                todayAtt['out_time'] as String?,
                                              ),
                                              style: const TextStyle(
                                                color: Colors.white,
                                                fontSize: 18,
                                                fontWeight: FontWeight.bold,
                                              ),
                                            ),
                                          ],
                                        ),
                                      ),
                                      IconButton(
                                        onPressed: () =>
                                            context.go('/attendance'),
                                        icon: const Icon(
                                          Icons.arrow_forward_ios,
                                          color: Colors.white,
                                          size: 18,
                                        ),
                                      ),
                                    ],
                                  ),
                                ],
                              ),
                            ),
                            const SizedBox(height: 16),

                            // Quick Action Grid
                            GridView.count(
                              crossAxisCount: 3,
                              shrinkWrap: true,
                              physics: const NeverScrollableScrollPhysics(),
                              mainAxisSpacing: 10,
                              crossAxisSpacing: 10,
                              childAspectRatio: 1.08,
                              children: [
                                _QuickTile(
                                  icon: Icons.event_available,
                                  label: l10n.attendanceTab,
                                  color: PoruaColors.success,
                                  onTap: () => context.go('/attendance'),
                                ),
                                _QuickTile(
                                  icon: Icons.receipt_long,
                                  label: l10n.feesTitle,
                                  color: PoruaColors.royalBlue,
                                  onTap: () => context.push('/fees'),
                                ),
                                _QuickTile(
                                  icon: Icons.assessment,
                                  label: l10n.resultsTab,
                                  color: Colors.indigo,
                                  onTap: () => context.go('/results'),
                                ),
                                _QuickTile(
                                  icon: Icons.campaign,
                                  label: l10n.noticesTitle,
                                  color: PoruaColors.warning,
                                  onTap: () => context.push('/notices'),
                                ),
                                _QuickTile(
                                  icon: Icons.calendar_month,
                                  label: 'Calendar',
                                  color: PoruaColors.skyBlue,
                                  onTap: () => context.push('/calendar'),
                                ),
                                _QuickTile(
                                  icon: Icons.menu_book,
                                  label: 'Library',
                                  color: Colors.deepPurple,
                                  onTap: () => context.push('/library'),
                                ),
                              ],
                            ),
                            const SizedBox(height: 16),

                            // Fee Due Alert
                            if (totalDue > 0) ...[
                              Card(
                                color: PoruaColors.danger.withAlpha(18),
                                child: ListTile(
                                  leading: const Icon(
                                    Icons.warning_amber_rounded,
                                    color: PoruaColors.danger,
                                  ),
                                  title: Text(
                                    '${l10n.totalDue}: $symbol${feeSummary['total_due']}',
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w700,
                                      color: PoruaColors.danger,
                                    ),
                                  ),
                                  subtitle: Text(
                                    '${l10n.totalPaid}: $symbol${feeSummary['total_paid'] ?? '0.00'}',
                                  ),
                                  trailing: const Icon(Icons.chevron_right),
                                  onTap: () => context.push('/fees'),
                                ),
                              ),
                              const SizedBox(height: 12),
                            ],

                            // Latest Result
                            if (latestResult != null) ...[
                              Card(
                                child: ListTile(
                                  leading: const Icon(
                                    Icons.emoji_events_outlined,
                                    color: PoruaColors.royalBlue,
                                  ),
                                  title: Text(
                                    latestResult['exam_name'] as String? ??
                                        l10n.resultsTab,
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                                  subtitle: Text(
                                    'Grade ${latestResult['grade']} · GPA ${latestResult['gpa']} · ${latestResult['percentage']}%',
                                  ),
                                  trailing: const Icon(Icons.chevron_right),
                                  onTap: () => context.go('/results'),
                                ),
                              ),
                              const SizedBox(height: 12),
                            ],

                            // Recent Notices
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Text(
                                  l10n.noticesTitle,
                                  style:
                                      Theme.of(context).textTheme.titleMedium,
                                ),
                                TextButton(
                                  onPressed: () => context.push('/notices'),
                                  child: const Text('See all'),
                                ),
                              ],
                            ),
                            if (notices.isEmpty)
                              const Card(
                                child: Padding(
                                  padding: EdgeInsets.all(16),
                                  child: Text('No recent notices.'),
                                ),
                              )
                            else
                              for (final n in notices)
                                Card(
                                  child: ListTile(
                                    leading: const Icon(
                                      Icons.campaign_outlined,
                                      color: PoruaColors.royalBlue,
                                    ),
                                    title: Text(
                                      n['title'] as String? ?? 'Notice',
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                    ),
                                    subtitle: Text(
                                      n['content'] as String? ?? '',
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                    ),
                                    trailing: const Icon(Icons.chevron_right),
                                    onTap: () =>
                                        context.push('/notices/${n['id']}'),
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

class _QuickTile extends StatelessWidget {
  const _QuickTile({
    required this.icon,
    required this.label,
    required this.color,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final Color color;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Padding(
          padding: const EdgeInsets.all(10),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              CircleAvatar(
                radius: 20,
                backgroundColor: color.withAlpha(26),
                child: Icon(icon, color: color, size: 22),
              ),
              const SizedBox(height: 8),
              Text(
                label,
                textAlign: TextAlign.center,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                      fontWeight: FontWeight.w600,
                    ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
