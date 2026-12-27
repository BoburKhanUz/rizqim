// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'products_missing_mxik.dart';

part 'data120.g.dart';

@JsonSerializable()
class Data120 {
  const Data120({
    required this.enabled,
    required this.tinSet,
    required this.taxRegime,
    required this.productsMissingMxik,
    required this.chargesMissingMxik,
  });

  factory Data120.fromJson(Map<String, Object?> json) =>
      _$Data120FromJson(json);

  final bool enabled;
  @JsonKey(name: 'tin_set')
  final bool tinSet;
  @JsonKey(name: 'tax_regime')
  final String? taxRegime;
  @JsonKey(name: 'products_missing_mxik')
  final List<ProductsMissingMxik> productsMissingMxik;
  @JsonKey(name: 'charges_missing_mxik')
  final List<String> chargesMissingMxik;

  Map<String, Object?> toJson() => _$Data120ToJson(this);
}
