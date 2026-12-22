// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'links5.dart';
import 'counts4.dart';

part 'data129.g.dart';

@JsonSerializable()
class Data129 {
  const Data129({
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

  factory Data129.fromJson(Map<String, Object?> json) =>
      _$Data129FromJson(json);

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
  final Links5 links;
  final Counts4 counts;
  @JsonKey(name: 'created_at')
  final String? createdAt;

  Map<String, Object?> toJson() => _$Data129ToJson(this);
}
