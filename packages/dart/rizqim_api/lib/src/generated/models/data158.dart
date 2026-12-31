// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'mode2.dart';
import 'chosen.dart';
import 'branches3.dart';

part 'data158.g.dart';

@JsonSerializable()
class Data158 {
  const Data158({
    required this.mode,
    required this.chosen,
    required this.minOrderAmount,
    required this.branches,
  });

  factory Data158.fromJson(Map<String, Object?> json) =>
      _$Data158FromJson(json);

  final Mode2 mode;
  final Chosen? chosen;
  @JsonKey(name: 'min_order_amount')
  final String minOrderAmount;
  final List<Branches3> branches;

  Map<String, Object?> toJson() => _$Data158ToJson(this);
}
