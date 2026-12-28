// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'channel4.dart';

part 'data374.g.dart';

@JsonSerializable()
class Data374 {
  const Data374({required this.channel, required this.queued});

  factory Data374.fromJson(Map<String, Object?> json) =>
      _$Data374FromJson(json);

  final Channel4 channel;
  final bool queued;

  Map<String, Object?> toJson() => _$Data374ToJson(this);
}
