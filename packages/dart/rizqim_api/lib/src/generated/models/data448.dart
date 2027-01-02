// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'channel.dart';

part 'data448.g.dart';

@JsonSerializable()
class Data448 {
  const Data448({required this.channel, required this.queued});

  factory Data448.fromJson(Map<String, Object?> json) =>
      _$Data448FromJson(json);

  final Channel channel;
  final bool queued;

  Map<String, Object?> toJson() => _$Data448ToJson(this);
}
