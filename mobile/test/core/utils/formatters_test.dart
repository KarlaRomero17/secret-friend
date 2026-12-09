import 'package:amigo_secreto/core/utils/formatters.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('teléfonos', () {
    test('normaliza espacios, guiones y prefijo 00', () {
      expect(normalizePhoneInput(' +503 7777-8888 '), '+50377778888');
      expect(normalizePhoneInput('00503 6666 5555'), '+50366665555');
      expect(normalizePhoneInput('+1 (555) 123-4567'), '+15551234567');
    });

    test('valida formato E.164 básico', () {
      expect(isValidE164('+50377778888'), isTrue);
      expect(isValidE164('77778888'), isFalse);
      expect(isValidE164('+0123'), isFalse);
      expect(isValidE164('+503'), isFalse);
    });

    test('enmascara salvo los últimos 4 dígitos', () {
      expect(Formatters.maskedPhone('+50377778888'), '••• 8888');
    });
  });

  group('formatos', () {
    test('fecha corta en español', () {
      expect(Formatters.date(DateTime(2026, 12, 24)), '24 dic 2026');
      expect(Formatters.date(null), '—');
    });

    test('dinero con separador de miles', () {
      expect(Formatters.money(1234.5), '\$1,234.50');
      expect(Formatters.money(null), '—');
    });

    test('fecha para la API', () {
      expect(Formatters.dateInput(DateTime(2026, 1, 5)), '2026-01-05');
    });
  });
}
