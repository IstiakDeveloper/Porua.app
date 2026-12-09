import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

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
      if (_loadedStudentId != reqStudentId) _data = null;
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
      setState(() {
        _data = res['data'] as Map<String, dynamic>;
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
        return (l10n.present, Icons.check_circle, Colors.green.shade700);
      case 'absent':
        return (l10n.absent, Icons.cancel, Colors.red.shade700);
      case 'late':
        return (l10n.late, Icons.schedule, Colors.orange.shade800);
      case 'half_day':
        return (l10n.halfDay, Icons.timelapse, Colors.amber.shade800);
      case 'holiday':
        return (l10n.holiday, Icons.celebration, Colors.blue.shade700);
      default:
        return (l10n.missing, Icons.remove_circle_outline, Colors.grey.shade600);
    }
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

    if (_loadedStudentId != session.selectedStudent?.id && !_loading && _error == null) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _load());
    }

    final summary = (_data?['summary'] as Map<String, dynamic>?) ?? {};
    final days = (_data?['days'] as List<dynamic>?) ?? [];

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
                  style: Theme.of(context).textTheme.titleMedium,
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
                children: [
                  Chip(label: Text('${l10n.present}: ${summary['present'] ?? 0}')),
                  Chip(label: Text('${l10n.absent}: ${summary['absent'] ?? 0}')),
                  Chip(label: Text('${l10n.late}: ${summary['late'] ?? 0}')),
                ],
              ),
            ),
          Expanded(
            child: _loading && _data == null
                ? const Center(child: CircularProgressIndicator())
                : _error != null && _data == null
                    ? Center(child: Text(_error!))
                    : RefreshIndicator(
                        onRefresh: () => _load(force: true),
                        child: ListView.builder(
                          itemCount: days.length,
                          itemBuilder: (ctx, i) {
                            final day = days[i] as Map<String, dynamic>;
                            final status = (day['status'] as String?) ?? 'missing';
                            final (label, icon, color) = _statusBadge(status, l10n);
                            return ListTile(
                              leading: Icon(icon, color: color),
                              title: Text('${day['date']} (${day['day_of_week']})'),
                              subtitle: day['reason'] != null
                                  ? Text(day['reason'] as String)
                                  : null,
                              trailing: Text(
                                label,
                                style: TextStyle(
                                  color: color,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                            );
                          },
                        ),
                      ),
          ),
        ],
      ),
    );
  }
}
