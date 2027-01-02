// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'mode2.dart';
import 'chosen.dart';
import 'branches3.dart';

part 'data176.g.dart';

@JsonSerializable()
class Data176 {
  const Data176({
    required this.mode,
    required this.chosen,
    required this.minOrderAmount,
    required this.branches,
  });

  factory Data176.fromJson(Map<String, Object?> json) =>
      _$Data176FromJson(json);

  final Mode2 mode;
  final Chosen? chosen;
  @JsonKey(name: 'min_order_amount')
  final String minOrderAmount;
  final List<Branches3> branches;

  Map<String, Object?> toJson() => _$Data176ToJson(this);
}
