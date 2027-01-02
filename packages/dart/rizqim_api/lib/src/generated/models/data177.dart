// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'mode2.dart';
import 'chosen.dart';
import 'branches4.dart';

part 'data177.g.dart';

@JsonSerializable()
class Data177 {
  const Data177({
    required this.mode,
    required this.chosen,
    required this.minOrderAmount,
    required this.branches,
  });

  factory Data177.fromJson(Map<String, Object?> json) =>
      _$Data177FromJson(json);

  final Mode2 mode;
  final Chosen? chosen;
  @JsonKey(name: 'min_order_amount')
  final String minOrderAmount;
  final List<Branches4> branches;

  Map<String, Object?> toJson() => _$Data177ToJson(this);
}
