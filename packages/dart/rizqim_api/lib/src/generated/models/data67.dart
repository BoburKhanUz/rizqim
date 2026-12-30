// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data67.g.dart';

@JsonSerializable()
class Data67 {
  const Data67({this.attemptsLeft, this.waitS, this.message});

  factory Data67.fromJson(Map<String, Object?> json) => _$Data67FromJson(json);

  @JsonKey(name: 'attempts_left')
  final int? attemptsLeft;
  @JsonKey(name: 'wait_s')
  final int? waitS;
  final String? message;

  Map<String, Object?> toJson() => _$Data67ToJson(this);
}
