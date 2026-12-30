// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data281.g.dart';

@JsonSerializable()
class Data281 {
  const Data281({
    required this.queued,
    required this.businessDate,
    required this.chats,
  });

  factory Data281.fromJson(Map<String, Object?> json) =>
      _$Data281FromJson(json);

  final bool queued;
  @JsonKey(name: 'business_date')
  final String businessDate;
  final int chats;

  Map<String, Object?> toJson() => _$Data281ToJson(this);
}
