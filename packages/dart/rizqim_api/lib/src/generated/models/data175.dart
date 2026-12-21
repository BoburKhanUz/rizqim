// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'distributions2.dart';

part 'data175.g.dart';

@JsonSerializable()
class Data175 {
  const Data175({required this.poolPeriod, required this.distributions});

  factory Data175.fromJson(Map<String, Object?> json) =>
      _$Data175FromJson(json);

  @JsonKey(name: 'pool_period')
  final String poolPeriod;
  final List<Distributions2> distributions;

  Map<String, Object?> toJson() => _$Data175ToJson(this);
}
