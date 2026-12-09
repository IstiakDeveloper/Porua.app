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
  int _tabIndex = 0;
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
            child: SizedBox(
              width: double.infinity,
              child: SegmentedButton<int>(
                segments: [
                  ButtonSegment(value: 0, label: Text(l10n.resultsTab)),
                  ButtonSegment(value: 1, label: Text(l10n.examsTitle)),
                ],
                selected: {_tabIndex},
                onSelectionChanged: (sel) =>
                    setState(() => _tabIndex = sel.first),
              ),
            ),
          ),
          Expanded(
            child: _loading && _loadedStudentId == null
                ? const SkeletonList(count: 4)
                : _error != null
                    ? PoruaEmptyState(
                        icon: Icons.cloud_off,
                        title: 'Could not load results',
                        subtitle: _error,
                        actionLabel: l10n.retryBtn,
                        onAction: () => _load(force: true),
                      )
                    : RefreshIndicator(
                        onRefresh: () => _load(force: true),
                        child: _tabIndex == 0
                            ? _results.isEmpty
                                ? ListView(
                                    children: const [
                                      SizedBox(height: 60),
                                      PoruaEmptyState(
                                        icon: Icons.assessment_outlined,
                                        title: 'No published results yet',
                                        subtitle:
                                            'Published exam marksheets will appear here.',
                                      ),
                                    ],
                                  )
                                : ListView.separated(
                                    padding: const EdgeInsets.all(16),
                                    itemCount: _results.length,
                                    separatorBuilder: (_, _) =>
                                        const SizedBox(height: 10),
                                    itemBuilder: (ctx, i) {
                                      final r =
                                          _results[i] as Map<String, dynamic>;
                                      final passed =
                                          (r['result_status'] as String? ??
                                                  'pass') ==
                                              'pass';
                                      return Card(
                                        child: ListTile(
                                          contentPadding:
                                              const EdgeInsets.symmetric(
                                            horizontal: 16,
                                            vertical: 8,
                                          ),
                                          leading: CircleAvatar(
                                            radius: 24,
                                            backgroundColor: (passed
                                                    ? PoruaColors.royalBlue
                                                    : PoruaColors.danger)
                                                .withAlpha(24),
                                            child: Text(
                                              '${r['grade'] ?? '-'}',
                                              style: TextStyle(
                                                fontWeight: FontWeight.w800,
                                                color: passed
                                                    ? PoruaColors.royalBlue
                                                    : PoruaColors.danger,
                                              ),
                                            ),
                                          ),
                                          title: Text(
                                            r['exam_name'] as String? ?? 'Exam',
                                            style: const TextStyle(
                                                fontWeight: FontWeight.w700),
                                          ),
                                          subtitle: Padding(
                                            padding:
                                                const EdgeInsets.only(top: 4),
                                            child: Text(
                                              'GPA ${r['gpa']} · ${r['obtained_marks']}/${r['total_marks']} (${r['percentage']}%)',
                                            ),
                                          ),
                                          trailing:
                                              const Icon(Icons.chevron_right),
                                          onTap: () => context
                                              .push('/results/${r['id']}'),
                                        ),
                                      );
                                    },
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
                                              fontWeight: FontWeight.w700),
                                        ),
                                        subtitle: Text(
                                            'Seat #${_seatPlan!['seat_number']}'),
                                      ),
                                    ),
                                    const SizedBox(height: 12),
                                  ],
                                  if (_schedules.isEmpty)
                                    const PoruaEmptyState(
                                      icon: Icons.event_note_outlined,
                                      title: 'No upcoming exams',
                                      subtitle:
                                          'Exam routines will appear once scheduled.',
                                    )
                                  else
                                    for (final s in _schedules) ...[
                                      Card(
                                        child: ListTile(
                                          leading: Container(
                                            padding: const EdgeInsets.all(10),
                                            decoration: BoxDecoration(
                                              color: PoruaColors.royalBlue
                                                  .withAlpha(22),
                                              borderRadius:
                                                  BorderRadius.circular(12),
                                            ),
                                            child: const Icon(
                                              Icons.schedule,
                                              color: PoruaColors.royalBlue,
                                            ),
                                          ),
                                          title: Text(
                                            '${s['subject_name']} (${s['exam_name']})',
                                            style: const TextStyle(
                                                fontWeight: FontWeight.w600),
                                          ),
                                          subtitle: Text(
                                            '${s['exam_date']} · ${s['start_time'] ?? ''} - ${s['end_time'] ?? ''}'
                                            '${s['room_number'] != null ? ' · Room ${s['room_number']}' : ''}',
                                          ),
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
      appBar:
          AppBar(title: Text(result['exam_name'] as String? ?? l10n.resultsTab)),
      body: Column(
        children: [
          const ActiveChildBanner(),
          if (!_loading && _error == null)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
              child: Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  gradient: const LinearGradient(
                    colors: [PoruaColors.deepNavy, PoruaColors.royalBlue],
                  ),
                  borderRadius: BorderRadius.circular(18),
                ),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceAround,
                  children: [
                    _HeroMetric(label: 'GPA', value: '${result['gpa'] ?? '-'}'),
                    _HeroMetric(
                        label: 'GRADE', value: '${result['grade'] ?? '-'}'),
                    _HeroMetric(
                      label: 'TOTAL',
                      value:
                          '${result['obtained_marks'] ?? 0}/${result['total_marks'] ?? 0}',
                    ),
                  ],
                ),
              ),
            ),
          Expanded(
            child: _loading
                ? const SkeletonList(count: 5)
                : _error != null
                    ? Center(child: Text(_error!))
                    : ListView.separated(
                        padding: const EdgeInsets.all(16),
                        itemCount: marks.length,
                        separatorBuilder: (_, _) => const SizedBox(height: 10),
                        itemBuilder: (ctx, i) {
                          final m = marks[i] as Map<String, dynamic>;
                          final total =
                              double.tryParse('${m['total_marks'] ?? 100}') ??
                                  100.0;
                          final obt =
                              double.tryParse('${m['obtained_marks'] ?? 0}') ??
                                  0.0;
                          final ratio =
                              total > 0 ? (obt / total).clamp(0.0, 1.0) : 0.0;
                          final absent = m['is_absent'] == true;

                          return Card(
                            child: Padding(
                              padding: const EdgeInsets.all(14),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    children: [
                                      Expanded(
                                        child: Text(
                                          m['subject_name'] as String? ??
                                              'Subject',
                                          style: const TextStyle(
                                              fontWeight: FontWeight.w700),
                                        ),
                                      ),
                                      PoruaStatusPill(
                                        label: absent
                                            ? 'ABSENT'
                                            : 'Grade ${m['grade']}',
                                        color: absent
                                            ? PoruaColors.danger
                                            : PoruaColors.royalBlue,
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 8),
                                  ClipRRect(
                                    borderRadius: BorderRadius.circular(6),
                                    child: LinearProgressIndicator(
                                      value: absent ? 0 : ratio,
                                      minHeight: 6,
                                      backgroundColor:
                                          PoruaColors.royalBlue.withAlpha(22),
                                      valueColor: AlwaysStoppedAnimation<Color>(
                                        absent
                                            ? PoruaColors.danger
                                            : PoruaColors.royalBlue,
                                      ),
                                    ),
                                  ),
                                  const SizedBox(height: 8),
                                  Row(
                                    mainAxisAlignment:
                                        MainAxisAlignment.spaceBetween,
                                    children: [
                                      Text(
                                        'GP ${m['grade_point']}'
                                        '${m['theory_marks'] != null ? ' · Theory ${m['theory_marks']}' : ''}'
                                        '${m['practical_marks'] != null ? ' · Practical ${m['practical_marks']}' : ''}',
                                        style: Theme.of(ctx).textTheme.bodySmall,
                                      ),
                                      Text(
                                        '${m['obtained_marks']} / ${m['total_marks']}',
                                        style: const TextStyle(
                                            fontWeight: FontWeight.w700),
                                      ),
                                    ],
                                  ),
                                ],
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

class _HeroMetric extends StatelessWidget {
  const _HeroMetric({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Text(
          label,
          style: TextStyle(
            color: Colors.white.withAlpha(190),
            fontSize: 11,
            fontWeight: FontWeight.w600,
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
