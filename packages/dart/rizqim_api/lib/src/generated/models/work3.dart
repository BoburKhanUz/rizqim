// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff3.dart';

part 'work3.g.dart';

@JsonSerializable()
class Work3 {
  const Work3({
    this.delivery,
    this.pickup,
    this.deliveryFee,
    this.open,
    this.close,
    this.staff,
  });

  factory Work3.fromJson(Map<String, Object?> json) => _$Work3FromJson(json);

  final bool? delivery;
  final bool? pickup;
  @JsonKey(name: 'delivery_fee')
  final num? deliveryFee;
  final String? open;
  final String? close;
  final Staff3? staff;

  Map<String, Object?> toJson() => _$Work3ToJson(this);
}
