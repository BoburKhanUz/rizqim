// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'ticket10.dart';

part 'data437.g.dart';

@JsonSerializable()
class Data437 {
  const Data437({
    required this.requestId,
    required this.claimed,
    required this.ticket,
  });

  factory Data437.fromJson(Map<String, Object?> json) =>
      _$Data437FromJson(json);

  @JsonKey(name: 'request_id')
  final String requestId;
  final bool claimed;
  final Ticket10? ticket;

  Map<String, Object?> toJson() => _$Data437ToJson(this);
}
