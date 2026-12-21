// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data183.g.dart';

@JsonSerializable()
class Data183 {
  const Data183({required this.changed, required this.brandId});

  factory Data183.fromJson(Map<String, Object?> json) =>
      _$Data183FromJson(json);

  final String changed;
  @JsonKey(name: 'brand_id')
  final int? brandId;

  Map<String, Object?> toJson() => _$Data183ToJson(this);
}
