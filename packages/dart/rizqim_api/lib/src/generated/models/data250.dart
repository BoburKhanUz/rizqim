// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data250.g.dart';

@JsonSerializable()
class Data250 {
  const Data250({required this.changed, required this.brandId});

  factory Data250.fromJson(Map<String, Object?> json) =>
      _$Data250FromJson(json);

  final String changed;
  @JsonKey(name: 'brand_id')
  final int? brandId;

  Map<String, Object?> toJson() => _$Data250ToJson(this);
}
