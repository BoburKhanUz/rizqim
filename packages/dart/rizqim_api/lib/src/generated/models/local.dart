// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'products_missing_package_sample.dart';

part 'local.g.dart';

@JsonSerializable()
class Local {
  const Local({
    required this.fiscalEnabled,
    required this.komitentIdKind,
    required this.komitentId,
    required this.productsMissingMxik,
    required this.productsMissingPackage,
    required this.productsMissingPackageSample,
    required this.chargesMissingMxik,
    required this.chargesMissingPackage,
  });

  factory Local.fromJson(Map<String, Object?> json) => _$LocalFromJson(json);

  @JsonKey(name: 'fiscal_enabled')
  final bool fiscalEnabled;
  @JsonKey(name: 'komitent_id_kind')
  final String? komitentIdKind;
  @JsonKey(name: 'komitent_id')
  final String? komitentId;
  @JsonKey(name: 'products_missing_mxik')
  final int productsMissingMxik;
  @JsonKey(name: 'products_missing_package')
  final int productsMissingPackage;
  @JsonKey(name: 'products_missing_package_sample')
  final List<ProductsMissingPackageSample> productsMissingPackageSample;
  @JsonKey(name: 'charges_missing_mxik')
  final List<String> chargesMissingMxik;
  @JsonKey(name: 'charges_missing_package')
  final List<String> chargesMissingPackage;

  Map<String, Object?> toJson() => _$LocalToJson(this);
}
