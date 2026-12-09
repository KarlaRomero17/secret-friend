abstract final class Formatters {
  static const List<String> _months = [
    'ene',
    'feb',
    'mar',
    'abr',
    'may',
    'jun',
    'jul',
    'ago',
    'sep',
    'oct',
    'nov',
    'dic',
  ];

  static String date(DateTime? value) {
    if (value == null) return '—';
    return '${value.day} ${_months[value.month - 1]} ${value.year}';
  }

  static String dateTime(DateTime? value) {
    if (value == null) return '—';
    final hour = value.hour.toString().padLeft(2, '0');
    final minute = value.minute.toString().padLeft(2, '0');
    return '${date(value)}, $hour:$minute';
  }

  static String dateInput(DateTime value) {
    final month = value.month.toString().padLeft(2, '0');
    final day = value.day.toString().padLeft(2, '0');
    return '${value.year}-$month-$day';
  }

  static String money(double? value) {
    if (value == null) return '—';
    final formatted = value.toStringAsFixed(2);
    final parts = formatted.split('.');
    final intPart = parts.first;
    final buffer = StringBuffer();
    for (var i = 0; i < intPart.length; i++) {
      if (i > 0 && (intPart.length - i) % 3 == 0) buffer.write(',');
      buffer.write(intPart[i]);
    }
    return '\$$buffer.${parts[1]}';
  }

  static String phone(String value) => normalizePhoneInput(value);

  static String maskedPhone(String value) {
    final visible = value.length <= 4
        ? value
        : value.substring(value.length - 4);
    return '••• $visible';
  }
}

String normalizePhoneInput(String input) {
  var cleaned = input.trim().replaceAll(RegExp(r'[\s\-().]'), '');
  if (cleaned.startsWith('00')) {
    cleaned = '+${cleaned.substring(2)}';
  }
  return cleaned;
}

bool isValidE164(String normalized) {
  return RegExp(r'^\+[1-9]\d{6,14}$').hasMatch(normalized);
}
