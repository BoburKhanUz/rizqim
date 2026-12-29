// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'subscriptions.dart';

part 'data66.g.dart';

@JsonSerializable()
class Data66 {
  const Data66({required this.subscriptions, required this.awayUntil});

  factory Data66.fromJson(Map<String, Object?> json) => _$Data66FromJson(json);

  final List<Subscriptions> subscriptions;
  @JsonKey(name: 'away_until')
  final String? awayUntil;

  Map<String, Object?> toJson() => _$Data66ToJson(this);
}
