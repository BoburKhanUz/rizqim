// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'period14.g.dart';

@JsonSerializable()
class Period14 {
  const Period14({required this.from, required this.to});

  factory Period14.fromJson(Map<String, Object?> json) =>
      _$Period14FromJson(json);

  final String from;
  final String? to;

  Map<String, Object?> toJson() => _$Period14ToJson(this);
}
