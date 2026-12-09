import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../app/theme.dart';
import '../../core/session_state.dart';
import '../../l10n/app_localizations.dart';
import '../common/portal_widgets.dart';
import '../notifications/notifications_screen.dart';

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
      try {
        final notifRes = await ref.read(apiClientProvider).get(
              inst.origin,
              '/notifications',
              token: token,
            );
        if (mounted) {
          ref.read(unreadNotificationCountProvider.notifier).state =
              (notifRes['unread_count'] as num?)?.toInt() ?? 0;
        }
      } catch (_) {}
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
    final monthAtt =
        (_dashboard?['monthly_attendance_summary'] as Map<String, dynamic>?) ??
            {};
    final totalRec = (monthAtt['total_recorded'] as num?)?.toInt() ?? 0;
    final presentRec = (monthAtt['present'] as num?)?.toInt() ?? 0;
    final attRatio = totalRec > 0 ? (presentRec / totalRec).clamp(0.0, 1.0) : 0.0;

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
            const PoruaBrandIcon(size: 26),
            const SizedBox(width: 10),
            Expanded(
              child: Text(
                session.institute?.name ?? l10n.homeTab,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontWeight: FontWeight.w800),
              ),
            ),
          ],
        ),
        actions: [
          Consumer(
            builder: (ctx, ref, _) {
              final unread = ref.watch(unreadNotificationCountProvider);
              return IconButton(
                tooltip: 'Notifications',
                onPressed: () => context.push('/notifications'),
                icon: Badge.count(
                  count: unread,
                  isLabelVisible: unread > 0,
                  child: const Icon(Icons.notifications_outlined),
                ),
              );
            },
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
                      ? PoruaEmptyState(
                          icon: Icons.cloud_off,
                          title: 'Could not load dashboard',
                          subtitle: _error,
                          actionLabel: l10n.retryBtn,
                          onAction: () => _load(force: true),
                        )
                      : ListView(
                          padding: const EdgeInsets.all(16),
                          children: [
                            // Hero Attendance & Punch Card
                            Container(
                              padding: const EdgeInsets.all(18),
                              decoration: BoxDecoration(
                                gradient: const LinearGradient(
                                  begin: Alignment.topLeft,
                                  end: Alignment.bottomRight,
                                  colors: [
                                    PoruaColors.deepNavy,
                                    PoruaColors.royalBlue,
                                    PoruaColors.royalIndigo,
                                  ],
                                ),
                                borderRadius: BorderRadius.circular(20),
                                boxShadow: [
                                  BoxShadow(
                                    color: PoruaColors.royalBlue.withAlpha(55),
                                    blurRadius: 18,
                                    offset: const Offset(0, 8),
                                  ),
                                ],
                              ),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    mainAxisAlignment:
                                        MainAxisAlignment.spaceBetween,
                                    children: [
                                      Text(
                                        "Today's Attendance",
                                        style: TextStyle(
                                          color: Colors.white.withAlpha(200),
                                          fontWeight: FontWeight.w600,
                                          fontSize: 13,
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
                                            fontSize: 11,
                                            fontWeight: FontWeight.w800,
                                          ),
                                        ),
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 16),
                                  Row(
                                    children: [
                                      _PunchBlock(
                                        label: 'CHECK IN',
                                        value: _formatTime(
                                            todayAtt['in_time'] as String?),
                                      ),
                                      const SizedBox(width: 24),
                                      _PunchBlock(
                                        label: 'CHECK OUT',
                                        value: _formatTime(
                                            todayAtt['out_time'] as String?),
                                      ),
                                      const Spacer(),
                                      IconButton.filled(
                                        style: IconButton.styleFrom(
                                          backgroundColor:
                                              Colors.white.withAlpha(30),
                                        ),
                                        onPressed: () =>
                                            context.go('/attendance'),
                                        icon: const Icon(
                                          Icons.arrow_forward,
                                          color: Colors.white,
                                        ),
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 16),
                                  Row(
                                    mainAxisAlignment:
                                        MainAxisAlignment.spaceBetween,
                                    children: [
                                      Text(
                                        'Monthly Attendance ($presentRec/$totalRec days)',
                                        style: TextStyle(
                                          color: Colors.white.withAlpha(200),
                                          fontSize: 12,
                                        ),
                                      ),
                                      Text(
                                        '${(attRatio * 100).round()}%',
                                        style: const TextStyle(
                                          color: Colors.white,
                                          fontWeight: FontWeight.bold,
                                          fontSize: 12,
                                        ),
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 6),
                                  ClipRRect(
                                    borderRadius: BorderRadius.circular(6),
                                    child: LinearProgressIndicator(
                                      value: attRatio,
                                      minHeight: 6,
                                      backgroundColor:
                                          Colors.white.withAlpha(45),
                                      valueColor:
                                          const AlwaysStoppedAnimation<Color>(
                                        PoruaColors.skyBlue,
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            const SizedBox(height: 18),

                            // Quick Action Grid
                            GridView.count(
                              crossAxisCount: 3,
                              shrinkWrap: true,
                              physics: const NeverScrollableScrollPhysics(),
                              mainAxisSpacing: 10,
                              crossAxisSpacing: 10,
                              childAspectRatio: 1.05,
                              children: [
                                _QuickTile(
                                  icon: Icons.event_available_rounded,
                                  label: l10n.attendanceTab,
                                  color: PoruaColors.success,
                                  onTap: () => context.go('/attendance'),
                                ),
                                _QuickTile(
                                  icon: Icons.receipt_long_rounded,
                                  label: l10n.feesTitle,
                                  color: PoruaColors.royalBlue,
                                  onTap: () => context.push('/fees'),
                                ),
                                _QuickTile(
                                  icon: Icons.assessment_rounded,
                                  label: l10n.resultsTab,
                                  color: Colors.indigo,
                                  onTap: () => context.go('/results'),
                                ),
                                _QuickTile(
                                  icon: Icons.campaign_rounded,
                                  label: l10n.noticesTitle,
                                  color: PoruaColors.warning,
                                  onTap: () => context.push('/notices'),
                                ),
                                _QuickTile(
                                  icon: Icons.calendar_month_rounded,
                                  label: 'Calendar',
                                  color: PoruaColors.skyBlue,
                                  onTap: () => context.push('/calendar'),
                                ),
                                _QuickTile(
                                  icon: Icons.menu_book_rounded,
                                  label: 'Library',
                                  color: Colors.deepPurple,
                                  onTap: () => context.push('/library'),
                                ),
                              ],
                            ),
                            const SizedBox(height: 18),

                            // Financial Snapshot Card
                            Card(
                              child: InkWell(
                                onTap: () => context.push('/fees'),
                                borderRadius: BorderRadius.circular(16),
                                child: Padding(
                                  padding: const EdgeInsets.all(16),
                                  child: Row(
                                    children: [
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment:
                                              CrossAxisAlignment.start,
                                          children: [
                                            Text(
                                              l10n.totalPaid,
                                              style: Theme.of(context)
                                                  .textTheme
                                                  .bodySmall,
                                            ),
                                            const SizedBox(height: 2),
                                            Text(
                                              '$symbol${feeSummary['total_paid'] ?? '0.00'}',
                                              style: Theme.of(context)
                                                  .textTheme
                                                  .titleMedium
                                                  ?.copyWith(
                                                    color: PoruaColors.success,
                                                    fontWeight: FontWeight.w800,
                                                  ),
                                            ),
                                          ],
                                        ),
                                      ),
                                      Container(
                                        width: 1,
                                        height: 36,
                                        color: PoruaColors.borderLight,
                                      ),
                                      const SizedBox(width: 16),
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment:
                                              CrossAxisAlignment.start,
                                          children: [
                                            Text(
                                              l10n.totalDue,
                                              style: Theme.of(context)
                                                  .textTheme
                                                  .bodySmall,
                                            ),
                                            const SizedBox(height: 2),
                                            Text(
                                              '$symbol${feeSummary['total_due'] ?? '0.00'}',
                                              style: Theme.of(context)
                                                  .textTheme
                                                  .titleMedium
                                                  ?.copyWith(
                                                    color: totalDue > 0
                                                        ? PoruaColors.danger
                                                        : PoruaColors.success,
                                                    fontWeight: FontWeight.w800,
                                                  ),
                                            ),
                                          ],
                                        ),
                                      ),
                                      const Icon(Icons.chevron_right),
                                    ],
                                  ),
                                ),
                              ),
                            ),
                            const SizedBox(height: 14),

                            // Latest Published Result
                            if (latestResult != null) ...[
                              Card(
                                child: ListTile(
                                  contentPadding: const EdgeInsets.symmetric(
                                    horizontal: 16,
                                    vertical: 6,
                                  ),
                                  leading: CircleAvatar(
                                    backgroundColor:
                                        PoruaColors.royalBlue.withAlpha(24),
                                    child: Text(
                                      '${latestResult['grade'] ?? '-'}',
                                      style: const TextStyle(
                                        color: PoruaColors.royalBlue,
                                        fontWeight: FontWeight.w800,
                                      ),
                                    ),
                                  ),
                                  title: Text(
                                    latestResult['exam_name'] as String? ??
                                        l10n.resultsTab,
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w700,
                                    ),
                                  ),
                                  subtitle: Text(
                                    'GPA ${latestResult['gpa']} · ${latestResult['percentage']}%',
                                  ),
                                  trailing: const Icon(Icons.chevron_right),
                                  onTap: () => context.go('/results'),
                                ),
                              ),
                              const SizedBox(height: 14),
                            ],

                            // Recent Notices
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Text(
                                  l10n.noticesTitle,
                                  style: Theme.of(context)
                                      .textTheme
                                      .titleMedium
                                      ?.copyWith(fontWeight: FontWeight.w700),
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
                              for (final n in notices) ...[
                                Card(
                                  child: ListTile(
                                    leading: CircleAvatar(
                                      backgroundColor:
                                          PoruaColors.warning.withAlpha(26),
                                      child: const Icon(
                                        Icons.campaign_outlined,
                                        color: PoruaColors.warning,
                                      ),
                                    ),
                                    title: Text(
                                      n['title'] as String? ?? 'Notice',
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: const TextStyle(
                                        fontWeight: FontWeight.w600,
                                      ),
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
                                const SizedBox(height: 8),
                              ],
                          ],
                        ),
            ),
          ),
        ],
      ),
    );
  }
}

class _PunchBlock extends StatelessWidget {
  const _PunchBlock({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          label,
          style: TextStyle(
            color: Colors.white.withAlpha(180),
            fontSize: 10,
            fontWeight: FontWeight.w600,
            letterSpacing: 0.5,
          ),
        ),
        const SizedBox(height: 2),
        Text(
          value,
          style: const TextStyle(
            color: Colors.white,
            fontSize: 18,
            fontWeight: FontWeight.w800,
          ),
        ),
      ],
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
              Container(
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(
                  color: color.withAlpha(24),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(icon, color: color, size: 22),
              ),
              const SizedBox(height: 8),
              Text(
                label,
                textAlign: TextAlign.center,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                      fontWeight: FontWeight.w700,
                    ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
