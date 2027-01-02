// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data44.g.dart';

@JsonSerializable()
class Data44 {
  const Data44({this.due, this.attemptsLeft, this.waitS});

  factory Data44.fromJson(Map<String, Object?> json) => _$Data44FromJson(json);

  final String? due;
  @JsonKey(name: 'attempts_left')
  final int? attemptsLeft;
  @JsonKey(name: 'wait_s')
  final int? waitS;

  Map<String, Object?> toJson() => _$Data44ToJson(this);
}
