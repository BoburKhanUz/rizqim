// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data68.g.dart';

@JsonSerializable()
class Data68 {
  const Data68({this.attemptsLeft, this.waitS, this.message});

  factory Data68.fromJson(Map<String, Object?> json) => _$Data68FromJson(json);

  @JsonKey(name: 'attempts_left')
  final int? attemptsLeft;
  @JsonKey(name: 'wait_s')
  final int? waitS;
  final String? message;

  Map<String, Object?> toJson() => _$Data68ToJson(this);
}
