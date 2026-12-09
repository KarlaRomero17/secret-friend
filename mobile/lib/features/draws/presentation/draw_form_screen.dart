import 'package:amigo_secreto/core/utils/formatters.dart';
import 'package:amigo_secreto/features/dashboard/application/dashboard_providers.dart';
import 'package:amigo_secreto/features/draws/application/draw_providers.dart';
import 'package:amigo_secreto/features/draws/data/models/draw_item.dart';
import 'package:amigo_secreto/features/draws/data/repositories/draws_repository.dart';
import 'package:amigo_secreto/shared/widgets/primary_button.dart';
import 'package:amigo_secreto/shared/widgets/state_views.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

class DrawFormScreen extends ConsumerStatefulWidget {
  const DrawFormScreen({super.key, this.drawId});

  final int? drawId;

  @override
  ConsumerState<DrawFormScreen> createState() => _DrawFormScreenState();
}

class _DrawFormScreenState extends ConsumerState<DrawFormScreen> {
  final _formKey = GlobalKey<FormState>();
  final _nameController = TextEditingController();
  final _descriptionController = TextEditingController();
  final _budgetController = TextEditingController();
  DateTime? _eventDate;
  bool _loading = false;
  bool _initialized = false;
  String? _error;

  bool get _isEditing => widget.drawId != null;

  @override
  void dispose() {
    _nameController.dispose();
    _descriptionController.dispose();
    _budgetController.dispose();
    super.dispose();
  }

  void _populate(DrawItem draw) {
    if (_initialized) return;
    _initialized = true;
    _nameController.text = draw.name;
    _descriptionController.text = draw.description ?? '';
    _budgetController.text = draw.budget?.toStringAsFixed(2) ?? '';
    _eventDate = draw.eventDate;
  }

  Future<void> _pickDate() async {
    final now = DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: _eventDate ?? now.add(const Duration(days: 18)),
      firstDate: DateTime(now.year - 5),
      lastDate: DateTime(now.year + 5),
    );
    if (picked != null) {
      setState(() => _eventDate = picked);
    }
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    if (_eventDate == null) {
      setState(() => _error = 'Selecciona la fecha del intercambio.');
      return;
    }

    final budgetText = _budgetController.text.trim().replaceAll(',', '.');
    final budget = budgetText.isEmpty ? null : double.tryParse(budgetText);

    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final repository = ref.read(drawsRepositoryProvider);
      final description = _descriptionController.text.trim();
      late final DrawItem saved;

      if (_isEditing) {
        saved = await repository.update(
          widget.drawId!,
          name: _nameController.text.trim(),
          description: description.isEmpty ? null : description,
          eventDate: _eventDate,
          budget: budget,
        );
      } else {
        saved = await repository.create(
          name: _nameController.text.trim(),
          description: description.isEmpty ? null : description,
          eventDate: _eventDate!,
          budget: budget,
        );
      }

      ref.invalidate(drawsListProvider);
      ref.invalidate(drawDetailProvider(saved.id));
      ref.invalidate(dashboardSummaryProvider);

      if (!mounted) return;
      if (_isEditing) {
        if (context.canPop()) {
          context.pop();
        } else {
          context.go('/sorteos/${saved.id}');
        }
      } else {
        context.go('/sorteos/${saved.id}');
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
      final detail = ref.watch(drawDetailProvider(widget.drawId!));
      return detail.when(
        loading: () => const Scaffold(body: LoadingView()),
        error: (error, _) => Scaffold(
          appBar: AppBar(title: const Text('Editar sorteo')),
          body: ErrorView(message: describeError(error)),
        ),
        data: (draw) {
          _populate(draw);
          return _buildForm();
        },
      );
    }
    return _buildForm();
  }

  Widget _buildForm() {
    return Scaffold(
      appBar: AppBar(
        title: Text(_isEditing ? 'Editar sorteo' : 'Nuevo sorteo'),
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
                    labelText: 'Nombre del evento',
                    prefixIcon: Icon(Icons.celebration_outlined),
                  ),
                  validator: (value) => (value ?? '').trim().isEmpty
                      ? 'El nombre es obligatorio.'
                      : null,
                ),
                const SizedBox(height: 14),
                TextFormField(
                  controller: _descriptionController,
                  minLines: 3,
                  maxLines: 5,
                  decoration: const InputDecoration(
                    labelText: 'Descripción (opcional)',
                    prefixIcon: Icon(Icons.notes_outlined),
                    alignLabelWithHint: true,
                  ),
                ),
                const SizedBox(height: 14),
                InkWell(
                  onTap: _pickDate,
                  borderRadius: BorderRadius.circular(16),
                  child: InputDecorator(
                    decoration: const InputDecoration(
                      labelText: 'Fecha del intercambio',
                      prefixIcon: Icon(Icons.event_outlined),
                    ),
                    child: Text(
                      _eventDate == null
                          ? 'Selecciona una fecha'
                          : Formatters.date(_eventDate),
                    ),
                  ),
                ),
                const SizedBox(height: 14),
                TextFormField(
                  controller: _budgetController,
                  keyboardType: const TextInputType.numberWithOptions(
                    decimal: true,
                  ),
                  decoration: const InputDecoration(
                    labelText: 'Presupuesto del regalo (opcional)',
                    prefixIcon: Icon(Icons.savings_outlined),
                  ),
                  validator: (value) {
                    final text = (value ?? '').trim().replaceAll(',', '.');
                    if (text.isEmpty) return null;
                    final parsed = double.tryParse(text);
                    if (parsed == null) return 'Escribe un número válido.';
                    if (parsed < 0) return 'No puede ser negativo.';
                    return null;
                  },
                ),
                const SizedBox(height: 24),
                PrimaryButton(
                  label: _isEditing ? 'Guardar cambios' : 'Crear sorteo',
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
