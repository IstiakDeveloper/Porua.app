import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../app/theme.dart';
import '../../core/session_state.dart';
import '../common/portal_widgets.dart';

class CalendarScreen extends ConsumerStatefulWidget {
  const CalendarScreen({super.key});

  @override
  ConsumerState<CalendarScreen> createState() => _CalendarScreenState();
}

class _CalendarScreenState extends ConsumerState<CalendarScreen> {
  final DateTime _month = DateTime.now();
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
            '/students/${student.id}/calendar',
            token: token,
            queryParameters: {'month': DateFormat('yyyy-MM').format(_month)},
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
    final holidays = (_data?['holidays'] as List<dynamic>?) ?? [];
    final events = (_data?['events'] as List<dynamic>?) ?? [];

    return Scaffold(
      appBar: AppBar(title: const Text('Academic Calendar')),
      body: Column(
        children: [
          const ActiveChildBanner(),
          Expanded(
            child: _loading
                ? const SkeletonList(count: 4)
                : _error != null
                    ? Center(child: Text(_error!))
                    : ListView(
                        padding: const EdgeInsets.all(16),
                        children: [
                          Text(
                            'Holidays (${DateFormat('MMMM yyyy').format(_month)})',
                            style: Theme.of(context).textTheme.titleMedium,
                          ),
                          const SizedBox(height: 8),
                          if (holidays.isEmpty)
                            const Card(
                              child: Padding(
                                padding: EdgeInsets.all(16),
                                child: Text('No holidays this month.'),
                              ),
                            )
                          else
                            for (final h in holidays)
                              Card(
                                child: ListTile(
                                  leading: const Icon(
                                    Icons.celebration,
                                    color: PoruaColors.info,
                                  ),
                                  title: Text(h['title'] as String? ?? 'Holiday'),
                                  subtitle: Text('${h['date'] ?? ''}'),
                                ),
                              ),
                          const SizedBox(height: 20),
                          Text(
                            'Events',
                            style: Theme.of(context).textTheme.titleMedium,
                          ),
                          const SizedBox(height: 8),
                          if (events.isEmpty)
                            const Card(
                              child: Padding(
                                padding: EdgeInsets.all(16),
                                child: Text('No events scheduled this month.'),
                              ),
                            )
                          else
                            for (final ev in events)
                              Card(
                                child: ListTile(
                                  leading: const Icon(
                                    Icons.event_note,
                                    color: PoruaColors.royalBlue,
                                  ),
                                  title: Text(ev['title'] as String? ?? 'Event'),
                                  subtitle: Text('${ev['start_date'] ?? ''}'),
                                ),
                              ),
                        ],
                      ),
          ),
        ],
      ),
    );
  }
}

class LibraryScreen extends ConsumerStatefulWidget {
  const LibraryScreen({super.key});

  @override
  ConsumerState<LibraryScreen> createState() => _LibraryScreenState();
}

class _LibraryScreenState extends ConsumerState<LibraryScreen> {
  List<dynamic> _books = [];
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
            '/students/${student.id}/library',
            token: token,
          );
      if (!mounted) return;
      setState(() {
        _books = (res['data']?['issued_books'] as List<dynamic>?) ?? [];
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
    return Scaffold(
      appBar: AppBar(title: const Text('Library Books')),
      body: Column(
        children: [
          const ActiveChildBanner(),
          Expanded(
            child: _loading
                ? const SkeletonList(count: 3)
                : _error != null
                    ? Center(child: Text(_error!))
                    : _books.isEmpty
                        ? const Center(child: Text('No books currently issued.'))
                        : ListView.builder(
                            padding: const EdgeInsets.all(16),
                            itemCount: _books.length,
                            itemBuilder: (ctx, i) {
                              final b = _books[i] as Map<String, dynamic>;
                              final overdue = b['is_overdue'] == true;
                              return Card(
                                child: ListTile(
                                  leading: Icon(
                                    Icons.menu_book,
                                    color: overdue
                                        ? PoruaColors.danger
                                        : PoruaColors.royalBlue,
                                  ),
                                  title: Text(b['title'] as String? ?? 'Book'),
                                  subtitle: Text('Due: ${b['due_date'] ?? '-'}'),
                                  trailing: overdue
                                      ? const Text(
                                          'OVERDUE',
                                          style: TextStyle(
                                            color: PoruaColors.danger,
                                            fontWeight: FontWeight.bold,
                                          ),
                                        )
                                      : null,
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

class StudentProfileScreen extends ConsumerStatefulWidget {
  const StudentProfileScreen({super.key});

  @override
  ConsumerState<StudentProfileScreen> createState() =>
      _StudentProfileScreenState();
}

class _StudentProfileScreenState extends ConsumerState<StudentProfileScreen> {
  Map<String, dynamic>? _profile;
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
            '/students/${student.id}/profile',
            token: token,
          );
      if (!mounted) return;
      setState(() {
        _profile = res['data'] as Map<String, dynamic>;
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
    final student = ref.watch(sessionProvider).selectedStudent;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Student Profile'),
        actions: [
          if (student != null)
            IconButton(
              tooltip: 'Digital ID Card',
              onPressed: () => showDigitalIdCard(context, ref, student),
              icon: const Icon(Icons.badge_outlined),
            ),
        ],
      ),
      body: _loading
          ? const SkeletonList(count: 5)
          : _error != null
              ? Center(child: Text(_error!))
              : ListView(
                  padding: const EdgeInsets.all(16),
                  children: [
                    for (final entry in [
                      ('Full Name', _profile?['full_name']),
                      ('Student ID', _profile?['admission_number']),
                      ('Class', _profile?['class_name']),
                      ('Section', _profile?['section_name']),
                      ('Roll Number', _profile?['roll_number']),
                      ('Date of Birth', _profile?['date_of_birth']),
                      ('Blood Group', _profile?['blood_group']),
                      ('Father', _profile?['father_name']),
                      ('Mother', _profile?['mother_name']),
                      ('Guardian Phone', _profile?['guardian_phone']),
                      ('Address', _profile?['present_address']),
                    ])
                      if (entry.$2 != null && entry.$2.toString().isNotEmpty)
                        Card(
                          child: ListTile(
                            title: Text(
                              entry.$1,
                              style: Theme.of(context).textTheme.bodySmall,
                            ),
                            subtitle: Text(
                              entry.$2.toString(),
                              style: Theme.of(context)
                                  .textTheme
                                  .titleSmall
                                  ?.copyWith(fontWeight: FontWeight.w600),
                            ),
                          ),
                        ),
                  ],
                ),
    );
  }
}
