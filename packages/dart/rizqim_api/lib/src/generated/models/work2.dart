// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff2.dart';

part 'work2.g.dart';

@JsonSerializable()
class Work2 {
  const Work2({
    required this.delivery,
    required this.pickup,
    required this.deliveryFee,
    required this.open,
    required this.close,
    required this.staff,
  });

  factory Work2.fromJson(Map<String, Object?> json) => _$Work2FromJson(json);

  final bool delivery;
  final bool pickup;
  @JsonKey(name: 'delivery_fee')
  final String? deliveryFee;
  final String? open;
  final String? close;
  final Staff2? staff;

  Map<String, Object?> toJson() => _$Work2ToJson(this);
}
