// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'couriers2.g.dart';

@JsonSerializable()
class Couriers2 {
  const Couriers2({
    required this.id,
    required this.name,
    required this.deliveredCount,
  });

  factory Couriers2.fromJson(Map<String, Object?> json) =>
      _$Couriers2FromJson(json);

  final int id;
  final String name;
  @JsonKey(name: 'delivered_count')
  final int deliveredCount;

  Map<String, Object?> toJson() => _$Couriers2ToJson(this);
}
