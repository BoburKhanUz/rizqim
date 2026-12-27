// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'distributions2.dart';

part 'data232.g.dart';

@JsonSerializable()
class Data232 {
  const Data232({required this.poolPeriod, required this.distributions});

  factory Data232.fromJson(Map<String, Object?> json) =>
      _$Data232FromJson(json);

  @JsonKey(name: 'pool_period')
  final String poolPeriod;
  final List<Distributions2> distributions;

  Map<String, Object?> toJson() => _$Data232ToJson(this);
}
