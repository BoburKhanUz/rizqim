// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'subscriptions2.dart';

part 'data70.g.dart';

@JsonSerializable()
class Data70 {
  const Data70({required this.subscriptions, required this.awayUntil});

  factory Data70.fromJson(Map<String, Object?> json) => _$Data70FromJson(json);

  final List<Subscriptions2> subscriptions;
  @JsonKey(name: 'away_until')
  final String? awayUntil;

  Map<String, Object?> toJson() => _$Data70ToJson(this);
}
