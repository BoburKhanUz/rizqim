// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'subscriptions2.dart';

part 'data57.g.dart';

@JsonSerializable()
class Data57 {
  const Data57({required this.subscriptions, required this.awayUntil});

  factory Data57.fromJson(Map<String, Object?> json) => _$Data57FromJson(json);

  final List<Subscriptions2> subscriptions;
  @JsonKey(name: 'away_until')
  final String? awayUntil;

  Map<String, Object?> toJson() => _$Data57ToJson(this);
}
