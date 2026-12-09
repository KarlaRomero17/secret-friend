import 'package:amigo_secreto/features/draws/application/draw_providers.dart';
import 'package:amigo_secreto/features/participants/application/participant_providers.dart';
import 'package:amigo_secreto/shared/widgets/primary_button.dart';
import 'package:amigo_secreto/shared/widgets/state_views.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

class ParticipantsTabScreen extends ConsumerStatefulWidget {
  const ParticipantsTabScreen({super.key});

  @override
  ConsumerState<ParticipantsTabScreen> createState() =>
      _ParticipantsTabScreenState();
}

class _ParticipantsTabScreenState extends ConsumerState<ParticipantsTabScreen> {
  int? _selectedDrawId;

  @override
  Widget build(BuildContext context) {
    final drawsAsync = ref.watch(drawsListProvider(null));

    return Scaffold(
      appBar: AppBar(title: const Text('Participantes')),
      body: drawsAsync.when(
        loading: () => const LoadingView(),
        error: (error, _) => ErrorView(
          message: describeError(error),
          onRetry: () => ref.invalidate(drawsListProvider(null)),
        ),
        data: (draws) {
          if (draws.isEmpty) {
            return EmptyView(
              title: 'Primero crea un sorteo',
              message: 'Los participantes se registran dentro de cada sorteo.',
              actionLabel: 'Crear sorteo',
              onAction: () => context.go('/sorteos/nuevo'),
            );
          }

          final selected = draws.firstWhere(
            (d) => d.id == _selectedDrawId,
            orElse: () => draws.first,
          );
          final participants = ref.watch(participantsProvider(selected.id));

          return ListView(
            padding: const EdgeInsets.all(20),
            children: [
              const Text(
                'Elige un sorteo para ver y gestionar a sus participantes.',
              ),
              const SizedBox(height: 14),
              DropdownButtonFormField<int>(
                key: ValueKey(selected.id),
                initialValue: selected.id,
                decoration: const InputDecoration(
                  labelText: 'Sorteo',
                  prefixIcon: Icon(Icons.card_giftcard_outlined),
                ),
                items: [
                  for (final draw in draws)
                    DropdownMenuItem(value: draw.id, child: Text(draw.name)),
                ],
                onChanged: (value) => setState(() => _selectedDrawId = value),
              ),
              const SizedBox(height: 18),
              participants.when(
                loading: () => const LoadingView(),
                error: (error, _) => ErrorView(
                  message: describeError(error),
                  onRetry: () =>
                      ref.invalidate(participantsProvider(selected.id)),
                ),
                data: (items) => items.isEmpty
                    ? const EmptyView(
                        title: 'Sin participantes',
                        message: 'Este sorteo todavía no tiene participantes registrados.',
                        icon: Icons.person_off_outlined,
                      )
                    : Column(
                        children: [
                          for (final participant in items)
                            ListTile(
                              leading: CircleAvatar(
                                child: Text(
                                  participant.name.isEmpty
                                      ? '?'
                                      : participant.name[0].toUpperCase(),
                                ),
                              ),
                              title: Text(participant.name),
                              subtitle: Text(participant.phone),
                            ),
                        ],
                      ),
              ),
              const SizedBox(height: 16),
              PrimaryButton(
                label: 'Gestionar participantes',
                icon: Icons.people_outline,
                onPressed: () =>
                    context.push('/sorteos/${selected.id}/participantes'),
              ),
            ],
          );
        },
      ),
    );
  }
}
