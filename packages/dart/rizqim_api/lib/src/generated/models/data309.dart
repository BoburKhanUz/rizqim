// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines40.dart';
import 'room_fee4.dart';
import 'channels4.dart';

part 'data309.g.dart';

@JsonSerializable()
class Data309 {
  const Data309({
    required this.text,
    required this.lines,
    required this.roomFee,
    required this.channels,
  });

  factory Data309.fromJson(Map<String, Object?> json) =>
      _$Data309FromJson(json);

  final String text;
  final List<Lines40> lines;
  @JsonKey(name: 'room_fee')
  final RoomFee4? roomFee;
  final Channels4 channels;

  Map<String, Object?> toJson() => _$Data309ToJson(this);
}
