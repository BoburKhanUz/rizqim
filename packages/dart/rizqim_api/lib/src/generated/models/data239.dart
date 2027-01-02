// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'links6.dart';
import 'counts5.dart';

part 'data239.g.dart';

@JsonSerializable()
class Data239 {
  const Data239({
    required this.id,
    required this.code,
    required this.name,
    required this.channel,
    required this.channelLabel,
    required this.startsAt,
    required this.endsAt,
    required this.isActive,
    required this.status,
    required this.statusLabel,
    required this.links,
    required this.counts,
    required this.createdAt,
  });

  factory Data239.fromJson(Map<String, Object?> json) =>
      _$Data239FromJson(json);

  final int id;
  final String code;
  final String name;
  final dynamic channel;
  @JsonKey(name: 'channel_label')
  final String channelLabel;
  @JsonKey(name: 'starts_at')
  final String? startsAt;
  @JsonKey(name: 'ends_at')
  final String? endsAt;
  @JsonKey(name: 'is_active')
  final bool isActive;
  final String status;
  @JsonKey(name: 'status_label')
  final String statusLabel;
  final Links6 links;
  final Counts5 counts;
  @JsonKey(name: 'created_at')
  final String? createdAt;

  Map<String, Object?> toJson() => _$Data239ToJson(this);
}
