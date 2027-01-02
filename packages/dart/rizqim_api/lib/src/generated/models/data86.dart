// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data86.g.dart';

@JsonSerializable()
class Data86 {
  const Data86({this.attemptsLeft, this.waitS, this.message});

  factory Data86.fromJson(Map<String, Object?> json) => _$Data86FromJson(json);

  @JsonKey(name: 'attempts_left')
  final int? attemptsLeft;
  @JsonKey(name: 'wait_s')
  final int? waitS;
  final String? message;

  Map<String, Object?> toJson() => _$Data86ToJson(this);
}
