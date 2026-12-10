import 'package:amigo_secreto/core/utils/formatters.dart';
import 'package:amigo_secreto/features/draws/application/draw_providers.dart';
import 'package:amigo_secreto/features/participants/application/participant_providers.dart';
import 'package:amigo_secreto/features/participants/data/models/participant_item.dart';
import 'package:amigo_secreto/features/participants/data/repositories/participants_repository.dart';
import 'package:amigo_secreto/shared/widgets/primary_button.dart';
import 'package:amigo_secreto/shared/widgets/state_views.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

class ParticipantsScreen extends ConsumerWidget {
  const ParticipantsScreen({super.key, required this.drawId});

  final int drawId;

  Future<void> _delete(
    BuildContext context,
    WidgetRef ref,
    ParticipantItem participant,
  ) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Eliminar participante'),
        content: Text(
          'Se eliminará a ${participant.name} y sus restricciones. Esta acción no se puede deshacer.',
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

    if (confirmed != true || !context.mounted) return;
    try {
      await ref
          .read(participantsRepositoryProvider)
          .delete(drawId, participant.id);
      ref.invalidate(participantsProvider(drawId));
      ref.invalidate(drawDetailProvider(drawId));
      ref.invalidate(drawsListProvider);
    } catch (error) {
      if (context.mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(describeError(error))));
      }
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final drawAsync = ref.watch(drawDetailProvider(drawId));
    final participantsAsync = ref.watch(participantsProvider(drawId));
    final editable = drawAsync.value?.isEditable ?? false;

    Future<void> refresh() async {
      ref.invalidate(participantsProvider(drawId));
      ref.invalidate(drawDetailProvider(drawId));
      await ref.read(participantsProvider(drawId).future);
    }

    return Scaffold(
      appBar: AppBar(title: const Text('Participantes')),
      floatingActionButton: editable
          ? FloatingActionButton.extended(
              onPressed: () =>
                  context.push('/sorteos/$drawId/participantes/nuevo'),
              icon: const Icon(Icons.person_add_outlined),
              label: const Text('Agregar'),
            )
          : null,
      body: participantsAsync.when(
        loading: () => const LoadingView(),
        error: (error, _) =>
            ErrorView(message: describeError(error), onRetry: refresh),
        data: (participants) => RefreshIndicator(
          onRefresh: refresh,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 96),
            children: [
              if (!editable && drawAsync.value != null)
                const Padding(
                  padding: EdgeInsets.only(bottom: 14),
                  child: ApiErrorBanner(
                    message:
                        'Este sorteo ya fue sorteado: la lista está congelada.',
                  ),
                ),
              if (participants.isEmpty)
                EmptyView(
                  title: 'Sin participantes',
                  message: editable
                      ? 'Agrega a las personas del intercambio con su número de teléfono (El Salvador, +503).'
                      : 'Este sorteo no registró participantes.',
                  actionLabel: editable ? 'Agregar participante' : null,
                  onAction: editable
                      ? () =>
                            context.push('/sorteos/$drawId/participantes/nuevo')
                      : null,
                )
              else
                for (final participant in participants)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 10),
                    child: AppCard(
                      child: Row(
                        children: [
                          CircleAvatar(
                            backgroundColor: Theme.of(context)
                                .colorScheme
                                .primary
                                .withValues(alpha: 0.14),
                            child: Text(
                              participant.name.isEmpty
                                  ? '?'
                                  : participant.name[0].toUpperCase(),
                              style: TextStyle(
                                color: Theme.of(context).colorScheme.primary,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  participant.name,
                                  style: const TextStyle(
                                    fontWeight: FontWeight.w700,
                                  ),
                                ),
                                Text(participant.phone),
                              ],
                            ),
                          ),
                          if (editable) ...[
                            IconButton(
                              icon: const Icon(Icons.edit_outlined),
                              tooltip: 'Editar',
                              onPressed: () => context.push(
                                '/sorteos/$drawId/participantes/${participant.id}/editar',
                              ),
                            ),
                            IconButton(
                              icon: const Icon(Icons.delete_outline),
                              tooltip: 'Eliminar',
                              onPressed: () =>
                                  _delete(context, ref, participant),
                            ),
                          ] else
                            const Icon(Icons.lock_outline, size: 18),
                        ],
                      ),
                    ),
                  ),
            ],
          ),
        ),
      ),
    );
  }
}

class ParticipantFormScreen extends ConsumerStatefulWidget {
  const ParticipantFormScreen({
    super.key,
    required this.drawId,
    this.participantId,
  });

  final int drawId;
  final int? participantId;

  @override
  ConsumerState<ParticipantFormScreen> createState() =>
      _ParticipantFormScreenState();
}

class _ParticipantFormScreenState extends ConsumerState<ParticipantFormScreen> {
  final _formKey = GlobalKey<FormState>();
  final _nameController = TextEditingController();
  final _phoneController = TextEditingController();
  bool _loading = false;
  bool _initialized = false;
  String? _error;

  bool get _isEditing => widget.participantId != null;

  @override
  void dispose() {
    _nameController.dispose();
    _phoneController.dispose();
    super.dispose();
  }

  void _populate(ParticipantItem participant) {
    if (_initialized) return;
    _initialized = true;
    _nameController.text = participant.name;
    _phoneController.text = _localSvPhone(participant.phone);
  }

  static String _localSvPhone(String phone) {
    var digits = phone.replaceAll(RegExp(r'\D'), '');
    if (digits.startsWith('503') && digits.length == 11) {
      digits = digits.substring(3);
    } else if (digits.length > 8) {
      digits = digits.substring(digits.length - 8);
    }
    if (digits.length > 8) digits = digits.substring(0, 8);
    if (digits.length > 4) {
      return '${digits.substring(0, 4)}-${digits.substring(4)}';
    }
    return digits;
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _loading = true;
      _error = null;
    });

    final digits = _phoneController.text.replaceAll(RegExp(r'\D'), '');
    final phone = '+503$digits';
    try {
      final repository = ref.read(participantsRepositoryProvider);
      if (_isEditing) {
        await repository.update(
          widget.drawId,
          widget.participantId!,
          _nameController.text.trim(),
          phone,
        );
      } else {
        await repository.create(
          widget.drawId,
          _nameController.text.trim(),
          phone,
        );
      }

      ref.invalidate(participantsProvider(widget.drawId));
      ref.invalidate(drawDetailProvider(widget.drawId));
      ref.invalidate(drawsListProvider);

      if (!mounted) return;
      if (context.canPop()) {
        context.pop();
      } else {
        context.go('/sorteos/${widget.drawId}/participantes');
      }
    } catch (error) {
      if (mounted) setState(() => _error = describeError(error));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_isEditing) {
      final participants = ref.watch(participantsProvider(widget.drawId));
      return participants.when(
        loading: () => const Scaffold(body: LoadingView()),
        error: (error, _) => Scaffold(
          appBar: AppBar(title: const Text('Editar participante')),
          body: ErrorView(message: describeError(error)),
        ),
        data: (items) {
          ParticipantItem? found;
          for (final item in items) {
            if (item.id == widget.participantId) found = item;
          }
          if (found == null) {
            return Scaffold(
              appBar: AppBar(title: const Text('Editar participante')),
              body: const ErrorView(
                message: 'El participante ya no existe en este sorteo.',
                icon: Icons.person_off_outlined,
              ),
            );
          }
          _populate(found);
          return _buildForm();
        },
      );
    }
    return _buildForm();
  }

  Widget _buildForm() {
    return Scaffold(
      appBar: AppBar(
        title: Text(_isEditing ? 'Editar participante' : 'Nuevo participante'),
      ),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(20),
          child: Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (_error != null) ...[
                  ApiErrorBanner(message: _error!),
                  const SizedBox(height: 16),
                ],
                TextFormField(
                  controller: _nameController,
                  decoration: const InputDecoration(
                    labelText: 'Nombre',
                    prefixIcon: Icon(Icons.person_outline),
                  ),
                  validator: (value) => (value ?? '').trim().isEmpty
                      ? 'El nombre es obligatorio.'
                      : null,
                ),
                const SizedBox(height: 14),
                TextFormField(
                  controller: _phoneController,
                  keyboardType: TextInputType.phone,
                  inputFormatters: const [_SvPhoneInputFormatter()],
                  decoration: const InputDecoration(
                    labelText: 'Teléfono',
                    prefixIcon: Icon(Icons.call_outlined),
                    prefixText: '+503 ',
                    hintText: '7777-8888',
                    helperText: 'Solo ingresa 8 dígitos (formato XXXX-XXXX).',
                  ),
                  validator: (value) {
                    final digits = (value ?? '').replaceAll(RegExp(r'\D'), '');
                    if (digits.isEmpty) {
                      return 'El teléfono es obligatorio.';
                    }
                    if (digits.length != 8) {
                      return 'Ingresa 8 dígitos (ejemplo: 7777-8888).';
                    }
                    return null;
                  },
                ),
                const SizedBox(height: 8),
                const Text(
                  'Se guardará como +503 y solo se usará para el enlace/mensaje privado del sorteo.',
                ),
                const SizedBox(height: 24),
                PrimaryButton(
                  label: _isEditing
                      ? 'Guardar cambios'
                      : 'Agregar participante',
                  icon: Icons.check,
                  loading: _loading,
                  onPressed: _submit,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _SvPhoneInputFormatter extends TextInputFormatter {
  const _SvPhoneInputFormatter();

  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    final digits = newValue.text.replaceAll(RegExp(r'\D'), '');
    final limited = digits.length > 8 ? digits.substring(0, 8) : digits;
    final formatted = limited.length > 4
        ? '${limited.substring(0, 4)}-${limited.substring(4)}'
        : limited;
    return TextEditingValue(
      text: formatted,
      selection: TextSelection.collapsed(offset: formatted.length),
    );
  }
}
