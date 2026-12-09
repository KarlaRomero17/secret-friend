import 'package:amigo_secreto/features/draws/application/draw_providers.dart';
import 'package:amigo_secreto/features/exclusions/application/exclusion_providers.dart';
import 'package:amigo_secreto/features/exclusions/data/repositories/exclusions_repository.dart';
import 'package:amigo_secreto/features/participants/application/participant_providers.dart';
import 'package:amigo_secreto/shared/widgets/primary_button.dart';
import 'package:amigo_secreto/shared/widgets/state_views.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

class ExclusionsScreen extends ConsumerStatefulWidget {
  const ExclusionsScreen({super.key, required this.drawId});

  final int drawId;

  @override
  ConsumerState<ExclusionsScreen> createState() => _ExclusionsScreenState();
}

class _ExclusionsScreenState extends ConsumerState<ExclusionsScreen> {
  int? _giverId;
  int? _excludedId;
  bool _loading = false;
  String? _error;

  Future<void> _add() async {
    if (_giverId == null || _excludedId == null) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      await ref
          .read(exclusionsRepositoryProvider)
          .create(widget.drawId, _giverId!, _excludedId!);
      ref.invalidate(exclusionsProvider(widget.drawId));
      if (mounted) {
        setState(() {
          _giverId = null;
          _excludedId = null;
        });
      }
    } catch (error) {
      if (mounted) setState(() => _error = describeError(error));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _delete(int exclusionId) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Eliminar restricción'),
        content: const Text(
          'Esta restricción dejará de aplicarse en el sorteo.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('Cancelar'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Eliminar'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;

    try {
      await ref
          .read(exclusionsRepositoryProvider)
          .delete(widget.drawId, exclusionId);
      ref.invalidate(exclusionsProvider(widget.drawId));
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(describeError(error))));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final draw = ref.watch(drawDetailProvider(widget.drawId));
    final participants = ref.watch(participantsProvider(widget.drawId));
    final exclusions = ref.watch(exclusionsProvider(widget.drawId));
    final editable = draw.value?.isEditable ?? false;
    final people = participants.value ?? const [];

    return Scaffold(
      appBar: AppBar(title: const Text('Exclusiones')),
      body: participants.when(
        loading: () => const LoadingView(),
        error: (error, _) => ErrorView(message: describeError(error)),
        data: (_) => ListView(
          padding: const EdgeInsets.all(20),
          children: [
            const Text(
              'Define quién no puede regalarle a quién. Por ejemplo, para evitar que dos personas se asignen entre sí, agrega ambas restricciones.',
            ),
            if (!editable && draw.value != null) ...[
              const SizedBox(height: 14),
              const ApiErrorBanner(
                message: 'Este sorteo ya fue sorteado: las restricciones están congeladas.',
              ),
            ],
            const SizedBox(height: 16),
            if (_error != null) ...[
              ApiErrorBanner(message: _error!),
              const SizedBox(height: 14),
            ],
            if (people.length < 2)
              const EmptyView(
                title: 'Necesitas al menos 2 participantes',
                message: 'Agrega participantes al sorteo antes de configurar exclusiones.',
                icon: Icons.person_off_outlined,
              )
            else ...[
              AppCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    DropdownButtonFormField<int>(
                      key: ValueKey('giver-$_giverId'),
                      initialValue: _giverId,
                      decoration: const InputDecoration(
                        labelText: 'No puede regalarle a…',
                        prefixIcon: Icon(Icons.person_off_outlined),
                      ),
                      items: [
                        for (final person in people)
                          DropdownMenuItem(
                            value: person.id,
                            child: Text(person.name),
                          ),
                      ],
                      onChanged: editable
                          ? (value) {
                              setState(() {
                                _giverId = value;
                                if (_excludedId == value) _excludedId = null;
                              });
                            }
                          : null,
                    ),
                    const SizedBox(height: 12),
                    DropdownButtonFormField<int>(
                      key: ValueKey('excluded-$_excludedId-$_giverId'),
                      initialValue: _excludedId,
                      decoration: const InputDecoration(
                        labelText: 'Persona excluida',
                        prefixIcon: Icon(Icons.block_outlined),
                      ),
                      items: [
                        for (final person in people.where(
                          (p) => p.id != _giverId,
                        ))
                          DropdownMenuItem(
                            value: person.id,
                            child: Text(person.name),
                          ),
                      ],
                      onChanged: editable
                          ? (value) => setState(() => _excludedId = value)
                          : null,
                    ),
                    const SizedBox(height: 16),
                    PrimaryButton(
                      label: 'Agregar restricción',
                      icon: Icons.add,
                      loading: _loading,
                      onPressed:
                          (!editable || _giverId == null || _excludedId == null)
                          ? null
                          : _add,
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 22),
              Text(
                'Restricciones actuales',
                style: Theme.of(context).textTheme.titleMedium,
              ),
              const SizedBox(height: 10),
              exclusions.when(
                loading: () => const LoadingView(),
                error: (error, _) => ErrorView(
                  message: describeError(error),
                  onRetry: () =>
                      ref.invalidate(exclusionsProvider(widget.drawId)),
                ),
                data: (items) => items.isEmpty
                    ? const Text('Este sorteo no tiene restricciones.')
                    : Column(
                        children: [
                          for (final item in items)
                            Padding(
                              padding: const EdgeInsets.only(bottom: 10),
                              child: AppCard(
                                child: Row(
                                  children: [
                                    Expanded(
                                      child: Text(
                                        '${item.participantName ?? item.participantId} no puede regalarle a ${item.excludedParticipantName ?? item.excludedParticipantId}',
                                      ),
                                    ),
                                    if (editable)
                                      IconButton(
                                        icon: const Icon(Icons.delete_outline),
                                        tooltip: 'Eliminar restricción',
                                        onPressed: () => _delete(item.id),
                                      ),
                                  ],
                                ),
                              ),
                            ),
                        ],
                      ),
              ),
              if (!editable) ...[
                const SizedBox(height: 12),
                OutlinedButton.icon(
                  onPressed: () =>
                      context.push('/sorteos/${widget.drawId}/participantes'),
                  icon: const Icon(Icons.people_outline),
                  label: const Text('Ver participantes'),
                ),
              ],
            ],
          ],
        ),
      ),
    );
  }
}
