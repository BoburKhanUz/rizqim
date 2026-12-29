// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'poll_seconds.dart';
import 'reverb.dart';

part 'data492.g.dart';

@JsonSerializable()
class Data492 {
  const Data492({
    required this.status,
    required this.live,
    required this.heartbeatSeconds,
    required this.silenceSeconds,
    required this.pollSeconds,
    required this.reverb,
  });

  factory Data492.fromJson(Map<String, Object?> json) =>
      _$Data492FromJson(json);

  final String status;
  final bool live;
  @JsonKey(name: 'heartbeat_seconds')
  final int heartbeatSeconds;
  @JsonKey(name: 'silence_seconds')
  final int silenceSeconds;
  @JsonKey(name: 'poll_seconds')
  final PollSeconds pollSeconds;
  final Reverb? reverb;

  Map<String, Object?> toJson() => _$Data492ToJson(this);
}
