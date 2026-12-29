// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// What a kitchen ticket a till is asked to print says (pos_kitchen_ticket_requests.kind).
/// | |.
/// |---|.
/// | `sent` <br/> Dishes to cook. |.
/// | `void` <br/> "O'CHIRILDI": dishes of a printed ticket that are not to be cooked. |.
/// | `moved` <br/> "STOL O'ZGARDI": dishes of a printed ticket that go to another table now. |.
@JsonEnum()
enum KitchenTicketKind {
  @JsonValue('sent')
  sent('sent'),

  /// The name has been replaced because it contains a keyword. Original name: `void`.
  @JsonValue('void')
  valueVoid('void'),
  @JsonValue('moved')
  moved('moved'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const KitchenTicketKind(this.json);

  factory KitchenTicketKind.fromJson(String json) =>
      values.firstWhere((e) => e.json == json, orElse: () => $unknown);

  final String? json;
  String toJson() {
    final value = json;
    if (value == null) {
      throw StateError(
        'Cannot convert enum value with null JSON representation to String. '
        'This usually happens for \$unknown or @JsonValue(null) entries.',
      );
    }
    return value as String;
  }

  @override
  String toString() => json?.toString() ?? super.toString();

  /// Returns all defined enum values excluding the $unknown value.
  static List<KitchenTicketKind> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
