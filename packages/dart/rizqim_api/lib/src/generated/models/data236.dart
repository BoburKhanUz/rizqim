// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data236.g.dart';

@JsonSerializable()
class Data236 {
  const Data236({
    required this.queued,
    required this.businessDate,
    required this.chats,
  });

  factory Data236.fromJson(Map<String, Object?> json) =>
      _$Data236FromJson(json);

  final bool queued;
  @JsonKey(name: 'business_date')
  final String businessDate;
  final int chats;

  Map<String, Object?> toJson() => _$Data236ToJson(this);
}
