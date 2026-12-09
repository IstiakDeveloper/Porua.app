import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/session_state.dart';
import '../../l10n/app_localizations.dart';

class InstitutionSelectScreen extends ConsumerStatefulWidget {
  const InstitutionSelectScreen({super.key});

  @override
  ConsumerState<InstitutionSelectScreen> createState() =>
      _InstitutionSelectScreenState();
}

class _InstitutionSelectScreenState
    extends ConsumerState<InstitutionSelectScreen> {
  final _codeController = TextEditingController(text: 'MBNBD');

  @override
  void dispose() {
    _codeController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    await ref
        .read(sessionProvider.notifier)
        .selectInstitutionByCode(_codeController.text);
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context)!;
    final session = ref.watch(sessionProvider);

    return Scaffold(
      appBar: AppBar(title: Text(l10n.appTitle)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 420),
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Center(
                  child: Image.asset(
                    'assets/images/logo.png',
                    height: 64,
                    fit: BoxFit.contain,
                  ),
                ),
                const SizedBox(height: 20),
                Text(
                  l10n.selectInstitution,
                  style: Theme.of(context).textTheme.headlineSmall,
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 24),
                TextField(
                  controller: _codeController,
                  textCapitalization: TextCapitalization.characters,
                  decoration: InputDecoration(
                    labelText: l10n.schoolCodeLabel,
                    hintText: l10n.schoolCodeHint,
                    border: const OutlineInputBorder(),
                  ),
                ),
                if (session.errorMessage != null) ...[
                  const SizedBox(height: 12),
                  Text(
                    session.errorMessage!,
                    style: TextStyle(color: Theme.of(context).colorScheme.error),
                  ),
                ],
                const SizedBox(height: 20),
                FilledButton(
                  onPressed: session.isLoading ? null : _submit,
                  child: session.isLoading
                      ? const SizedBox(
                          height: 20,
                          width: 20,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : Text(l10n.continueBtn),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
