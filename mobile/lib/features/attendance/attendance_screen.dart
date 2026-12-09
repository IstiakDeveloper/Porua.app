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
      setState(() {
        _data = loaded;
        _selectedDay = days.isNotEmpty ? days.last as Map<String, dynamic> : null;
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
    final days = (_data?['days'] as List<dynamic>?) ?? [];
    final firstWeekdayOffset =
        DateTime(_selectedMonth.year, _selectedMonth.month, 1).weekday % 7;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.attendanceTab)),
      body: Column(
        children: [
          const ActiveChildBanner(),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                IconButton(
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
                  DateFormat('MMMM yyyy').format(_selectedMonth),
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(
                        fontWeight: FontWeight.w700,
                      ),
                ),
                IconButton(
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
          ),
          if (_data != null)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
              child: Wrap(
                spacing: 8,
                runSpacing: 6,
                children: [
                  Chip(
                    avatar: const Icon(Icons.check_circle,
                        size: 16, color: PoruaColors.success),
                    label: Text('${l10n.present}: ${summary['present'] ?? 0}'),
                  ),
                  Chip(
                    avatar: const Icon(Icons.cancel,
                        size: 16, color: PoruaColors.danger),
                    label: Text('${l10n.absent}: ${summary['absent'] ?? 0}'),
                  ),
                  Chip(
                    avatar: const Icon(Icons.schedule,
                        size: 16, color: PoruaColors.warning),
                    label: Text('${l10n.late}: ${summary['late'] ?? 0}'),
                  ),
                ],
              ),
            ),
          Expanded(
            child: _loading && _data == null
                ? const SkeletonList(count: 4)
                : _error != null && _data == null
                    ? Center(child: Text(_error!))
                    : RefreshIndicator(
                        onRefresh: () => _load(force: true),
                        child: ListView(
                          padding: const EdgeInsets.all(16),
                          children: [
                            // Weekday headers (Sun..Sat)
                            const Row(
                              mainAxisAlignment: MainAxisAlignment.spaceAround,
                              children: [
                                Text('Sun', style: TextStyle(fontSize: 12)),
                                Text('Mon', style: TextStyle(fontSize: 12)),
                                Text('Tue', style: TextStyle(fontSize: 12)),
                                Text('Wed', style: TextStyle(fontSize: 12)),
                                Text('Thu', style: TextStyle(fontSize: 12)),
                                Text('Fri', style: TextStyle(fontSize: 12)),
                                Text('Sat', style: TextStyle(fontSize: 12)),
                              ],
                            ),
                            const SizedBox(height: 8),
                            GridView.builder(
                              shrinkWrap: true,
                              physics: const NeverScrollableScrollPhysics(),
                              gridDelegate:
                                  const SliverGridDelegateWithFixedCrossAxisCount(
                                crossAxisCount: 7,
                                mainAxisSpacing: 6,
                                crossAxisSpacing: 6,
                              ),
                              itemCount: firstWeekdayOffset + days.length,
                              itemBuilder: (ctx, idx) {
                                if (idx < firstWeekdayOffset) {
                                  return const SizedBox.shrink();
                                }
                                final day = days[idx - firstWeekdayOffset]
                                    as Map<String, dynamic>;
                                final status =
                                    (day['status'] as String?) ?? 'missing';
                                final (_, _, color) = _statusBadge(status, l10n);
                                final dayNum =
                                    (day['date'] as String).split('-').last;
                                final isSelected =
                                    _selectedDay?['date'] == day['date'];

                                return InkWell(
                                  onTap: () => setState(() => _selectedDay = day),
                                  borderRadius: BorderRadius.circular(10),
                                  child: Container(
                                    decoration: BoxDecoration(
                                      color: color.withAlpha(
                                        status == 'missing' ? 20 : 38,
                                      ),
                                      borderRadius: BorderRadius.circular(10),
                                      border: isSelected
                                          ? Border.all(
                                              color: PoruaColors.royalBlue,
                                              width: 2,
                                            )
                                          : null,
                                    ),
                                    child: Center(
                                      child: Text(
                                        dayNum,
                                        style: TextStyle(
                                          fontWeight: FontWeight.w700,
                                          color: status == 'missing'
                                              ? Colors.grey
                                              : color,
                                        ),
                                      ),
                                    ),
                                  ),
                                );
                              },
                            ),
                            if (_selectedDay != null) ...[
                              const SizedBox(height: 16),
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
                                            Icon(icon, color: color),
                                            const SizedBox(width: 8),
                                            Expanded(
                                              child: Text(
                                                '${_selectedDay!['date']} (${_selectedDay!['day_of_week']})',
                                                style: Theme.of(ctx)
                                                    .textTheme
                                                    .titleSmall
                                                    ?.copyWith(
                                                      fontWeight:
                                                          FontWeight.w700,
                                                    ),
                                              ),
                                            ),
                                            Text(
                                              label,
                                              style: TextStyle(
                                                color: color,
                                                fontWeight: FontWeight.w700,
                                              ),
                                            ),
                                          ],
                                        ),
                                        const SizedBox(height: 10),
                                        Text(
                                          'In: ${_formatPunch(_selectedDay!['in_time'] as String?)}  ·  '
                                          'Out: ${_formatPunch(_selectedDay!['out_time'] as String?)}',
                                        ),
                                        if (_selectedDay!['reason'] != null)
                                          Padding(
                                            padding:
                                                const EdgeInsets.only(top: 6),
                                            child: Text(
                                              'Note: ${_selectedDay!['reason']}',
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
