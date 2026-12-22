// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'channels5.g.dart';

@JsonSerializable()
class Channels5 {
  const Channels5({required this.telegram});

  factory Channels5.fromJson(Map<String, Object?> json) =>
      _$Channels5FromJson(json);

  final bool telegram;

  Map<String, Object?> toJson() => _$Channels5ToJson(this);
}
