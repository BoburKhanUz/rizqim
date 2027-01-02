// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff.dart';

part 'work.g.dart';

@JsonSerializable()
class Work {
  const Work({
    required this.delivery,
    required this.pickup,
    required this.deliveryFee,
    required this.open,
    required this.close,
    required this.staff,
  });

  factory Work.fromJson(Map<String, Object?> json) => _$WorkFromJson(json);

  final bool delivery;
  final bool pickup;
  @JsonKey(name: 'delivery_fee')
  final String? deliveryFee;
  final String? open;
  final String? close;
  final Staff? staff;

  Map<String, Object?> toJson() => _$WorkToJson(this);
}
