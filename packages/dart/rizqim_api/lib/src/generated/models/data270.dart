// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data270.g.dart';

@JsonSerializable()
class Data270 {
  const Data270({
    required this.queued,
    required this.businessDate,
    required this.chats,
  });

  factory Data270.fromJson(Map<String, Object?> json) =>
      _$Data270FromJson(json);

  final bool queued;
  @JsonKey(name: 'business_date')
  final String businessDate;
  final int chats;

  Map<String, Object?> toJson() => _$Data270ToJson(this);
}
