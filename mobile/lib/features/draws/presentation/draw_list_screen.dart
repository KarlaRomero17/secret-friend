import 'package:amigo_secreto/core/utils/formatters.dart';
import 'package:amigo_secreto/features/draws/application/draw_providers.dart';
import 'package:amigo_secreto/shared/widgets/primary_button.dart';
import 'package:amigo_secreto/shared/widgets/state_views.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

class DrawListScreen extends ConsumerWidget {
  const DrawListScreen({super.key});

  static const _filters = <String?, String>{
    null: 'Todos',
    'draft': 'Borrador',
    'prepared': 'Preparado',
    'drawn': 'Sorteado',
    'finished': 'Finalizado',
  };

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final filter = ref.watch(drawStatusFilterProvider);
    final draws = ref.watch(drawsListProvider(filter));

    Future<void> refresh() async {
      ref.invalidate(drawsListProvider(filter));
      await ref.read(drawsListProvider(filter).future);
    }

    return Scaffold(
      appBar: AppBar(title: const Text('Mis sorteos')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => context.go('/sorteos/nuevo'),
        icon: const Icon(Icons.add),
        label: const Text('Nuevo'),
      ),
      body: Column(
        children: [
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 4),
            child: Row(
              children: [
                for (final entry in _filters.entries)
                  Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: ChoiceChip(
                      label: Text(entry.value),
                      selected: filter == entry.key,
                      onSelected: (_) => ref
                          .read(drawStatusFilterProvider.notifier)
                          .set(entry.key),
                    ),
                  ),
              ],
            ),
          ),
          Expanded(
            child: draws.when(
              loading: () => const LoadingView(),
              error: (error, _) =>
                  ErrorView(message: describeError(error), onRetry: refresh),
              data: (items) {
                if (items.isEmpty) {
                  return EmptyView(
                    title: 'Sin sorteos aquí',
                    message: filter == null
                        ? 'Crea tu primer sorteo para empezar.'
                        : 'No tienes sorteos con este estado.',
                    actionLabel: filter == null ? 'Crear sorteo' : null,
                    onAction: filter == null
                        ? () => context.go('/sorteos/nuevo')
                        : null,
                  );
                }

                return RefreshIndicator(
                  onRefresh: refresh,
                  child: ListView.separated(
                    padding: const EdgeInsets.fromLTRB(16, 12, 16, 96),
                    itemCount: items.length,
                    separatorBuilder: (_, _) => const SizedBox(height: 12),
                    itemBuilder: (context, index) {
                      final draw = items[index];
                      return AppCard(
                        child: InkWell(
                          borderRadius: BorderRadius.circular(20),
                          onTap: () => context.go('/sorteos/${draw.id}'),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Expanded(
                                    child: Text(
                                      draw.name,
                                      style: Theme.of(context)
                                          .textTheme
                                          .titleMedium,
                                    ),
                                  ),
                                  Chip(label: Text(draw.label)),
                                ],
                              ),
                              const SizedBox(height: 8),
                              Text(
                                '${Formatters.date(draw.eventDate)} · Presupuesto: ${Formatters.money(draw.budget)}',
                              ),
                              const SizedBox(height: 4),
                              Text('${draw.participantsCount} participante(s)'),
                            ],
                          ),
                        ),
                      );
                    },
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
