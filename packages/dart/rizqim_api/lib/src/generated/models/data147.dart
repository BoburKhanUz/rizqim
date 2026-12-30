// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'mode2.dart';
import 'chosen.dart';
import 'branches3.dart';

part 'data147.g.dart';

@JsonSerializable()
class Data147 {
  const Data147({
    required this.mode,
    required this.chosen,
    required this.minOrderAmount,
    required this.branches,
  });

  factory Data147.fromJson(Map<String, Object?> json) =>
      _$Data147FromJson(json);

  final Mode2 mode;
  final Chosen? chosen;
  @JsonKey(name: 'min_order_amount')
  final String minOrderAmount;
  final List<Branches3> branches;

  Map<String, Object?> toJson() => _$Data147ToJson(this);
}
