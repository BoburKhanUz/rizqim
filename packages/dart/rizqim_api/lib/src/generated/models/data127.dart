// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'links3.dart';
import 'counts2.dart';

part 'data127.g.dart';

@JsonSerializable()
class Data127 {
  const Data127({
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

  factory Data127.fromJson(Map<String, Object?> json) =>
      _$Data127FromJson(json);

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
  final Links3 links;
  final Counts2 counts;
  @JsonKey(name: 'created_at')
  final String? createdAt;

  Map<String, Object?> toJson() => _$Data127ToJson(this);
}
