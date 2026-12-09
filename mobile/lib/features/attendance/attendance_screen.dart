import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../app/theme.dart';
import '../../core/session_state.dart';
import '../../l10n/app_localizations.dart';
import '../common/portal_widgets.dart';

class AttendanceScreen extends ConsumerStatefulWidget {
  const AttendanceScreen({super.key});

  @override
  ConsumerState<AttendanceScreen> createState() => _AttendanceScreenState();
}

class _AttendanceScreenState extends ConsumerState<AttendanceScreen> {
  DateTime _selectedMonth = DateTime.now();
  Map<String, dynamic>? _data;
  Map<String, dynamic>? _selectedDay;
  bool _loading = false;
  String? _error;
  int? _loadedStudentId;
  String? _loadedMonthKey;

  String get _monthParam => DateFormat('yyyy-MM').format(_selectedMonth);

  Future<void> _load({bool force = false}) async {
    final session = ref.read(sessionProvider);
    final student = session.selectedStudent;
    final inst = session.institute;
    final token = session.token;
    if (student == null || inst == null || token == null) return;

    if (!force &&
        _loadedStudentId == student.id &&
        _loadedMonthKey == _monthParam &&
        _data != null) {
      return;
    }

    final reqGen = session.studentGeneration;
    final reqStudentId = student.id;
    final reqMonth = _monthParam;

    setState(() {
      _loading = true;
      _error = null;
      if (_loadedStudentId != reqStudentId) {
        _data = null;
        _selectedDay = null;
      }
    });

    try {
      final res = await ref.read(apiClientProvider).get(
            inst.origin,
            '/students/$reqStudentId/attendance',
            token: token,
            queryParameters: {'month': reqMonth},
          );
      if (!mounted) return;
      final current = ref.read(sessionProvider);
      if (current.studentGeneration != reqGen ||
          current.selectedStudent?.id != reqStudentId) {
        return;
      }
      final loaded = res['data'] as Map<String, dynamic>;
      final days = (loaded['days'] as List<dynamic>?) ?? [];
      final todayStr = DateFormat('yyyy-MM-dd').format(DateTime.now());
      final todayMatch = days.cast<Map<String, dynamic>>().where(
            (d) => d['date'] == todayStr,
          );
      setState(() {
        _data = loaded;
        _selectedDay = todayMatch.isNotEmpty
            ? todayMatch.first
            : (days.isNotEmpty ? days.last as Map<String, dynamic> : null);
        _loading = false;
        _loadedStudentId = reqStudentId;
        _loadedMonthKey = reqMonth;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e.toString();
      });
    }
  }

  (String, IconData, Color) _statusBadge(String status, AppLocalizations l10n) {
    switch (status) {
      case 'present':
        return (l10n.present, Icons.check_circle, PoruaColors.success);
      case 'absent':
        return (l10n.absent, Icons.cancel, PoruaColors.danger);
      case 'late':
        return (l10n.late, Icons.schedule, PoruaColors.warning);
      case 'half_day':
        return (l10n.halfDay, Icons.timelapse, PoruaColors.warning);
      case 'holiday':
        return (l10n.holiday, Icons.celebration, PoruaColors.info);
      default:
        return (l10n.missing, Icons.remove_circle_outline, Colors.blueGrey);
    }
  }

  String _formatPunch(String? iso) {
    if (iso == null || iso.isEmpty) return '--:--';
    final dt = DateTime.tryParse(iso)?.toLocal();
    if (dt == null) return '--:--';
    final h = dt.hour % 12 == 0 ? 12 : dt.hour % 12;
    final m = dt.minute.toString().padLeft(2, '0');
    return '$h:$m ${dt.hour >= 12 ? 'PM' : 'AM'}';
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context)!;
    final session = ref.watch(sessionProvider);

    ref.listen(sessionProvider, (prev, next) {
      if (prev?.selectedStudent?.id != next.selectedStudent?.id) {
        _load(force: true);
      }
    });

    if (session.students.isEmpty) {
      return Scaffold(
        appBar: AppBar(title: Text(l10n.attendanceTab)),
        body: const UnlinkedStudentCard(),
      );
    }

    if (_loadedStudentId != session.selectedStudent?.id &&
        !_loading &&
        _error == null) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _load());
    }

    final summary = (_data?['summary'] as Map<String, dynamic>?) ?? {};
    final presentCount = (summary['present'] as num?)?.toInt() ?? 0;
    final absentCount = (summary['absent'] as num?)?.toInt() ?? 0;
    final lateCount = (summary['late'] as num?)?.toInt() ?? 0;
    final totalRecorded = (summary['total_recorded'] as num?)?.toInt() ?? 0;
    final ratio = totalRecorded > 0
        ? ((presentCount + lateCount) / totalRecorded).clamp(0.0, 1.0)
        : 0.0;

    final days = (_data?['days'] as List<dynamic>?) ?? [];
    final firstWeekdayOffset =
        DateTime(_selectedMonth.year, _selectedMonth.month, 1).weekday % 7;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.attendanceTab)),
      body: Column(
        children: [
          const ActiveChildBanner(),
          Expanded(
            child: _loading && _data == null
                ? const SkeletonList(count: 4)
                : _error != null && _data == null
                    ? PoruaEmptyState(
                        icon: Icons.cloud_off,
                        title: 'Could not load attendance',
                        subtitle: _error,
                        actionLabel: l10n.retryBtn,
                        onAction: () => _load(force: true),
                      )
                    : RefreshIndicator(
                        onRefresh: () => _load(force: true),
                        child: ListView(
                          padding: const EdgeInsets.all(16),
                          children: [
                            // Month Navigation + Overview Ring
                            Card(
                              child: Padding(
                                padding: const EdgeInsets.all(16),
                                child: Column(
                                  children: [
                                    Row(
                                      mainAxisAlignment:
                                          MainAxisAlignment.spaceBetween,
                                      children: [
                                        IconButton.filledTonal(
                                          onPressed: () {
                                            setState(() {
                                              _selectedMonth = DateTime(
                                                _selectedMonth.year,
                                                _selectedMonth.month - 1,
                                              );
                                            });
                                            _load(force: true);
                                          },
                                          icon: const Icon(Icons.chevron_left),
                                        ),
                                        Text(
                                          DateFormat('MMMM yyyy')
                                              .format(_selectedMonth),
                                          style: Theme.of(context)
                                              .textTheme
                                              .titleMedium
                                              ?.copyWith(
                                                  fontWeight: FontWeight.w800),
                                        ),
                                        IconButton.filledTonal(
                                          onPressed: () {
                                            setState(() {
                                              _selectedMonth = DateTime(
                                                _selectedMonth.year,
                                                _selectedMonth.month + 1,
                                              );
                                            });
                                            _load(force: true);
                                          },
                                          icon: const Icon(Icons.chevron_right),
                                        ),
                                      ],
                                    ),
                                    const SizedBox(height: 16),
                                    Row(
                                      children: [
                                        SizedBox(
                                          height: 82,
                                          width: 82,
                                          child: CustomPaint(
                                            painter: _RingPainter(
                                              progress: ratio,
                                              color: PoruaColors.royalBlue,
                                              trackColor: PoruaColors.royalBlue
                                                  .withAlpha(30),
                                            ),
                                            child: Center(
                                              child: Text(
                                                '${(ratio * 100).round()}%',
                                                style: Theme.of(context)
                                                    .textTheme
                                                    .titleMedium
                                                    ?.copyWith(
                                                      fontWeight:
                                                          FontWeight.w800,
                                                    ),
                                              ),
                                            ),
                                          ),
                                        ),
                                        const SizedBox(width: 20),
                                        Expanded(
                                          child: Row(
                                            mainAxisAlignment:
                                                MainAxisAlignment.spaceAround,
                                            children: [
                                              _StatCol(
                                                label: l10n.present,
                                                value: '$presentCount',
                                                color: PoruaColors.success,
                                              ),
                                              _StatCol(
                                                label: l10n.absent,
                                                value: '$absentCount',
                                                color: PoruaColors.danger,
                                              ),
                                              _StatCol(
                                                label: l10n.late,
                                                value: '$lateCount',
                                                color: PoruaColors.warning,
                                              ),
                                            ],
                                          ),
                                        ),
                                      ],
                                    ),
                                  ],
                                ),
                              ),
                            ),
                            const SizedBox(height: 14),

                            // Calendar Grid Card
                            Card(
                              child: Padding(
                                padding: const EdgeInsets.all(14),
                                child: Column(
                                  children: [
                                    const Row(
                                      mainAxisAlignment:
                                          MainAxisAlignment.spaceAround,
                                      children: [
                                        Text('S',
                                            style: TextStyle(
                                                fontWeight: FontWeight.w700,
                                                fontSize: 12)),
                                        Text('M',
                                            style: TextStyle(
                                                fontWeight: FontWeight.w700,
                                                fontSize: 12)),
                                        Text('T',
                                            style: TextStyle(
                                                fontWeight: FontWeight.w700,
                                                fontSize: 12)),
                                        Text('W',
                                            style: TextStyle(
                                                fontWeight: FontWeight.w700,
                                                fontSize: 12)),
                                        Text('T',
                                            style: TextStyle(
                                                fontWeight: FontWeight.w700,
                                                fontSize: 12)),
                                        Text('F',
                                            style: TextStyle(
                                                fontWeight: FontWeight.w700,
                                                fontSize: 12)),
                                        Text('S',
                                            style: TextStyle(
                                                fontWeight: FontWeight.w700,
                                                fontSize: 12)),
                                      ],
                                    ),
                                    const SizedBox(height: 10),
                                    GridView.builder(
                                      shrinkWrap: true,
                                      physics:
                                          const NeverScrollableScrollPhysics(),
                                      gridDelegate:
                                          const SliverGridDelegateWithFixedCrossAxisCount(
                                        crossAxisCount: 7,
                                        mainAxisSpacing: 6,
                                        crossAxisSpacing: 6,
                                      ),
                                      itemCount:
                                          firstWeekdayOffset + days.length,
                                      itemBuilder: (ctx, idx) {
                                        if (idx < firstWeekdayOffset) {
                                          return const SizedBox.shrink();
                                        }
                                        final day =
                                            days[idx - firstWeekdayOffset]
                                                as Map<String, dynamic>;
                                        final status =
                                            (day['status'] as String?) ??
                                                'missing';
                                        final (_, _, color) =
                                            _statusBadge(status, l10n);
                                        final dayNum = (day['date'] as String)
                                            .split('-')
                                            .last;
                                        final isSelected =
                                            _selectedDay?['date'] ==
                                                day['date'];

                                        return InkWell(
                                          onTap: () => setState(
                                              () => _selectedDay = day),
                                          borderRadius:
                                              BorderRadius.circular(10),
                                          child: Container(
                                            decoration: BoxDecoration(
                                              color: status == 'missing'
                                                  ? Colors.transparent
                                                  : color.withAlpha(30),
                                              borderRadius:
                                                  BorderRadius.circular(10),
                                              border: isSelected
                                                  ? Border.all(
                                                      color:
                                                          PoruaColors.royalBlue,
                                                      width: 2,
                                                    )
                                                  : null,
                                            ),
                                            child: Column(
                                              mainAxisAlignment:
                                                  MainAxisAlignment.center,
                                              children: [
                                                Text(
                                                  dayNum,
                                                  style: TextStyle(
                                                    fontWeight: FontWeight.w700,
                                                    fontSize: 13,
                                                    color: status == 'missing'
                                                        ? Colors.grey
                                                        : color,
                                                  ),
                                                ),
                                                if (status != 'missing')
                                                  Container(
                                                    margin:
                                                        const EdgeInsets.only(
                                                            top: 2),
                                                    width: 5,
                                                    height: 5,
                                                    decoration: BoxDecoration(
                                                      color: color,
                                                      shape: BoxShape.circle,
                                                    ),
                                                  ),
                                              ],
                                            ),
                                          ),
                                        );
                                      },
                                    ),
                                  ],
                                ),
                              ),
                            ),

                            if (_selectedDay != null) ...[
                              const SizedBox(height: 14),
                              Builder(builder: (ctx) {
                                final status =
                                    (_selectedDay!['status'] as String?) ??
                                        'missing';
                                final (label, icon, color) =
                                    _statusBadge(status, l10n);
                                return Card(
                                  child: Padding(
                                    padding: const EdgeInsets.all(16),
                                    child: Column(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.start,
                                      children: [
                                        Row(
                                          children: [
                                            Expanded(
                                              child: Text(
                                                '${_selectedDay!['date']} · ${_selectedDay!['day_of_week']}',
                                                style: Theme.of(ctx)
                                                    .textTheme
                                                    .titleSmall
                                                    ?.copyWith(
                                                        fontWeight:
                                                            FontWeight.w700),
                                              ),
                                            ),
                                            PoruaStatusPill(
                                              label: label,
                                              color: color,
                                              icon: icon,
                                            ),
                                          ],
                                        ),
                                        const Divider(height: 20),
                                        Row(
                                          children: [
                                            const Icon(Icons.login, size: 16),
                                            const SizedBox(width: 6),
                                            Text(
                                              'In: ${_formatPunch(_selectedDay!['in_time'] as String?)}',
                                              style: const TextStyle(
                                                  fontWeight: FontWeight.w600),
                                            ),
                                            const SizedBox(width: 20),
                                            const Icon(Icons.logout, size: 16),
                                            const SizedBox(width: 6),
                                            Text(
                                              'Out: ${_formatPunch(_selectedDay!['out_time'] as String?)}',
                                              style: const TextStyle(
                                                  fontWeight: FontWeight.w600),
                                            ),
                                          ],
                                        ),
                                        if (_selectedDay!['reason'] != null)
                                          Padding(
                                            padding:
                                                const EdgeInsets.only(top: 8),
                                            child: Text(
                                              'Note: ${_selectedDay!['reason']}',
                                              style: Theme.of(ctx)
                                                  .textTheme
                                                  .bodySmall,
                                            ),
                                          ),
                                      ],
                                    ),
                                  ),
                                );
                              }),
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

class _StatCol extends StatelessWidget {
  const _StatCol({
    required this.label,
    required this.value,
    required this.color,
  });

  final String label;
  final String value;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Text(
          value,
          style: Theme.of(context).textTheme.titleLarge?.copyWith(
                fontWeight: FontWeight.w800,
                color: color,
              ),
        ),
        Text(label, style: Theme.of(context).textTheme.bodySmall),
      ],
    );
  }
}

class _RingPainter extends CustomPainter {
  const _RingPainter({
    required this.progress,
    required this.color,
    required this.trackColor,
  });

  final double progress;
  final Color color;
  final Color trackColor;

  @override
  void paint(Canvas canvas, Size size) {
    final center = Offset(size.width / 2, size.height / 2);
    final radius = (math.min(size.width, size.height) / 2) - 5;
    const stroke = 8.0;

    final trackPaint = Paint()
      ..color = trackColor
      ..style = PaintingStyle.stroke
      ..strokeWidth = stroke;

    final progPaint = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = stroke;

    canvas.drawCircle(center, radius, trackPaint);
    canvas.drawArc(
      Rect.fromCircle(center: center, radius: radius),
      -math.pi / 2,
      2 * math.pi * progress,
      false,
      progPaint,
    );
  }

  @override
  bool shouldRepaint(covariant _RingPainter oldDelegate) =>
      oldDelegate.progress != progress || oldDelegate.color != color;
}
