// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines34.dart';
import 'room_fee4.dart';
import 'channels4.dart';

part 'data291.g.dart';

@JsonSerializable()
class Data291 {
  const Data291({
    required this.text,
    required this.lines,
    required this.roomFee,
    required this.channels,
  });

  factory Data291.fromJson(Map<String, Object?> json) =>
      _$Data291FromJson(json);

  final String text;
  final List<Lines34> lines;
  @JsonKey(name: 'room_fee')
  final RoomFee4? roomFee;
  final Channels4 channels;

  Map<String, Object?> toJson() => _$Data291ToJson(this);
}
