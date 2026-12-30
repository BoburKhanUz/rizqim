// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'vat_total.g.dart';

@JsonSerializable()
class VatTotal {
  const VatTotal({required this.old, required this.newValue});

  factory VatTotal.fromJson(Map<String, Object?> json) =>
      _$VatTotalFromJson(json);

  final String old;

  /// The name has been replaced because it contains a keyword. Original name: `new`.
  /// The name has been replaced because it contains a keyword. Original name: `new`.
  /// The name has been replaced because it contains a keyword. Original name: `new`.
  @JsonKey(name: 'new')
  final String? newValue;

  Map<String, Object?> toJson() => _$VatTotalToJson(this);
}
