import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../app/theme.dart';
import '../../core/session_state.dart';
import '../../l10n/app_localizations.dart';
import '../common/portal_widgets.dart';

class ResultsScreen extends ConsumerStatefulWidget {
  const ResultsScreen({super.key});

  @override
  ConsumerState<ResultsScreen> createState() => _ResultsScreenState();
}

class _ResultsScreenState extends ConsumerState<ResultsScreen> {
  List<dynamic> _results = [];
  List<dynamic> _schedules = [];
  Map<String, dynamic>? _seatPlan;
  int _tabIndex = 0; // 0 = Results, 1 = Exams & Seat Plan
  bool _loading = false;
  String? _error;
  int? _loadedStudentId;

  Future<void> _load({bool force = false}) async {
    final session = ref.read(sessionProvider);
    final student = session.selectedStudent;
    final inst = session.institute;
    final token = session.token;
    if (student == null || inst == null || token == null) return;

    if (!force && _loadedStudentId == student.id) return;

    final reqGen = session.studentGeneration;
    final reqStudentId = student.id;

    setState(() {
      _loading = true;
      _error = null;
      if (_loadedStudentId != reqStudentId) {
        _results = [];
        _schedules = [];
        _seatPlan = null;
      }
    });

    try {
      final api = ref.read(apiClientProvider);
      final resultsRes = await api.get(
        inst.origin,
        '/students/$reqStudentId/results',
        token: token,
      );
      final examsRes = await api.get(
        inst.origin,
        '/students/$reqStudentId/exams',
        token: token,
      );

      if (!mounted) return;
      final current = ref.read(sessionProvider);
      if (current.studentGeneration != reqGen ||
          current.selectedStudent?.id != reqStudentId) {
        return;
      }

      setState(() {
        _results = (resultsRes['data']?['results'] as List<dynamic>?) ?? [];
        _schedules =
            (examsRes['data']?['upcoming_schedules'] as List<dynamic>?) ?? [];
        _seatPlan = examsRes['data']?['seat_plan'] as Map<String, dynamic>?;
        _loading = false;
        _loadedStudentId = reqStudentId;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e.toString();
      });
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
        appBar: AppBar(title: Text(l10n.resultsTab)),
        body: const UnlinkedStudentCard(),
      );
    }

    if (_loadedStudentId != session.selectedStudent?.id &&
        !_loading &&
        _error == null) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _load());
    }

    return Scaffold(
      appBar: AppBar(title: Text(l10n.resultsTab)),
      body: Column(
        children: [
          const ActiveChildBanner(),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
            child: SegmentedButton<int>(
              segments: [
                ButtonSegment(value: 0, label: Text(l10n.resultsTab)),
                ButtonSegment(value: 1, label: Text(l10n.examsTitle)),
              ],
              selected: {_tabIndex},
              onSelectionChanged: (sel) => setState(() => _tabIndex = sel.first),
            ),
          ),
          Expanded(
            child: _loading && _loadedStudentId == null
                ? const SkeletonList(count: 4)
                : _error != null
                    ? Center(child: Text(_error!))
                    : RefreshIndicator(
                        onRefresh: () => _load(force: true),
                        child: _tabIndex == 0
                            ? ListView(
                                padding: const EdgeInsets.all(16),
                                children: [
                                  if (_results.isEmpty)
                                    const Card(
                                      child: Padding(
                                        padding: EdgeInsets.all(20),
                                        child: Text('No published results yet.'),
                                      ),
                                    )
                                  else
                                    for (final r in _results)
                                      Card(
                                        child: ListTile(
                                          leading: CircleAvatar(
                                            backgroundColor:
                                                PoruaColors.royalBlue.withAlpha(24),
                                            child: Text(
                                              '${r['grade'] ?? '-'}',
                                              style: const TextStyle(
                                                fontWeight: FontWeight.bold,
                                                color: PoruaColors.royalBlue,
                                              ),
                                            ),
                                          ),
                                          title: Text(
                                            r['exam_name'] as String? ?? 'Exam',
                                            style: const TextStyle(
                                              fontWeight: FontWeight.w600,
                                            ),
                                          ),
                                          subtitle: Text(
                                            'GPA ${r['gpa']} · ${r['obtained_marks']}/${r['total_marks']} (${r['percentage']}%)',
                                          ),
                                          trailing: const Icon(Icons.chevron_right),
                                          onTap: () =>
                                              context.push('/results/${r['id']}'),
                                        ),
                                      ),
                                ],
                              )
                            : ListView(
                                padding: const EdgeInsets.all(16),
                                children: [
                                  if (_seatPlan != null) ...[
                                    Card(
                                      color: PoruaColors.royalBlue.withAlpha(18),
                                      child: ListTile(
                                        leading: const Icon(
                                          Icons.event_seat,
                                          color: PoruaColors.royalBlue,
                                        ),
                                        title: Text(
                                          'Seat Plan: ${_seatPlan!['hall_name']}',
                                          style: const TextStyle(
                                            fontWeight: FontWeight.w700,
                                          ),
                                        ),
                                        subtitle: Text(
                                          'Seat #${_seatPlan!['seat_number']}',
                                        ),
                                      ),
                                    ),
                                    const SizedBox(height: 12),
                                  ],
                                  if (_schedules.isEmpty)
                                    const Card(
                                      child: Padding(
                                        padding: EdgeInsets.all(20),
                                        child: Text(
                                            'No upcoming exam schedules.'),
                                      ),
                                    )
                                  else
                                    for (final s in _schedules)
                                      Card(
                                        child: ListTile(
                                          leading: const Icon(
                                            Icons.schedule,
                                            color: PoruaColors.royalBlue,
                                          ),
                                          title: Text(
                                            '${s['subject_name']} (${s['exam_name']})',
                                          ),
                                          subtitle: Text(
                                            '${s['exam_date']} · ${s['start_time'] ?? ''} - ${s['end_time'] ?? ''}'
                                            '${s['room_number'] != null ? ' · Room ${s['room_number']}' : ''}',
                                          ),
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

class ResultDetailScreen extends ConsumerStatefulWidget {
  const ResultDetailScreen({super.key, required this.resultId});

  final int resultId;

  @override
  ConsumerState<ResultDetailScreen> createState() => _ResultDetailScreenState();
}

class _ResultDetailScreenState extends ConsumerState<ResultDetailScreen> {
  Map<String, dynamic>? _data;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final session = ref.read(sessionProvider);
    final student = session.selectedStudent;
    final inst = session.institute;
    final token = session.token;
    if (student == null || inst == null || token == null) return;

    try {
      final res = await ref.read(apiClientProvider).get(
            inst.origin,
            '/students/${student.id}/results/${widget.resultId}',
            token: token,
          );
      if (!mounted) return;
      setState(() {
        _data = res['data'] as Map<String, dynamic>;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e.toString();
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context)!;
    final result = (_data?['result'] as Map<String, dynamic>?) ?? {};
    final marks = (_data?['marks'] as List<dynamic>?) ?? [];

    return Scaffold(
      appBar: AppBar(title: Text(result['exam_name'] as String? ?? l10n.resultsTab)),
      body: Column(
        children: [
          const ActiveChildBanner(),
          if (!_loading && _error == null)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
              child: Card(
                color: PoruaColors.royalBlue.withAlpha(18),
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.spaceAround,
                    children: [
                      Column(
                        children: [
                          const Text('GPA'),
                          Text(
                            '${result['gpa'] ?? '-'}',
                            style: Theme.of(context).textTheme.titleLarge,
                          ),
                        ],
                      ),
                      Column(
                        children: [
                          const Text('Grade'),
                          Text(
                            '${result['grade'] ?? '-'}',
                            style: Theme.of(context).textTheme.titleLarge,
                          ),
                        ],
                      ),
                      Column(
                        children: [
                          const Text('Marks'),
                          Text(
                            '${result['obtained_marks'] ?? 0}/${result['total_marks'] ?? 0}',
                            style: Theme.of(context).textTheme.titleMedium,
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
            ),
          Expanded(
            child: _loading
                ? const SkeletonList(count: 5)
                : _error != null
                    ? Center(child: Text(_error!))
                    : ListView.builder(
                        padding: const EdgeInsets.all(16),
                        itemCount: marks.length,
                        itemBuilder: (ctx, i) {
                          final m = marks[i] as Map<String, dynamic>;
                          return Card(
                            child: ListTile(
                              title: Text(
                                m['subject_name'] as String? ?? 'Subject',
                                style: const TextStyle(fontWeight: FontWeight.w600),
                              ),
                              subtitle: Text(
                                'Grade ${m['grade']} · GP ${m['grade_point']}'
                                '${m['theory_marks'] != null ? ' · Theory ${m['theory_marks']}' : ''}'
                                '${m['practical_marks'] != null ? ' · Practical ${m['practical_marks']}' : ''}',
                              ),
                              trailing: Text(
                                m['is_absent'] == true
                                    ? 'ABSENT'
                                    : '${m['obtained_marks']} / ${m['total_marks']}',
                                style: Theme.of(context).textTheme.titleSmall?.copyWith(
                                      color: m['is_absent'] == true
                                          ? PoruaColors.danger
                                          : null,
                                    ),
                              ),
                            ),
                          );
                        },
                      ),
          ),
        ],
      ),
    );
  }
}
