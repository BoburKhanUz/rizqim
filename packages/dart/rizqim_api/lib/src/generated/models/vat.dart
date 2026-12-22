// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'vat.g.dart';

@JsonSerializable()
class Vat {
  const Vat({
    required this.status,
    required this.payer,
    required this.taxRegime,
    required this.detail,
  });

  factory Vat.fromJson(Map<String, Object?> json) => _$VatFromJson(json);

  final String status;
  final bool? payer;
  @JsonKey(name: 'tax_regime')
  final String taxRegime;
  final String? detail;

  Map<String, Object?> toJson() => _$VatToJson(this);
}
