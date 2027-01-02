// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'channel.dart';

part 'data28.g.dart';

@JsonSerializable()
class Data28 {
  const Data28({required this.code, this.channel, this.botUrl});

  factory Data28.fromJson(Map<String, Object?> json) => _$Data28FromJson(json);

  final String? code;
  final Channel? channel;
  @JsonKey(name: 'bot_url')
  final String? botUrl;

  Map<String, Object?> toJson() => _$Data28ToJson(this);
}
