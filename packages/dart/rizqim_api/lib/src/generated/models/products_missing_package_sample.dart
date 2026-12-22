// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'products_missing_package_sample.g.dart';

@JsonSerializable()
class ProductsMissingPackageSample {
  const ProductsMissingPackageSample({required this.id, required this.name});

  factory ProductsMissingPackageSample.fromJson(Map<String, Object?> json) =>
      _$ProductsMissingPackageSampleFromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$ProductsMissingPackageSampleToJson(this);
}
