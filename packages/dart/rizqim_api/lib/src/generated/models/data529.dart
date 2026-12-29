// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data529.g.dart';

@JsonSerializable()
class Data529 {
  const Data529({required this.received});

  factory Data529.fromJson(Map<String, Object?> json) =>
      _$Data529FromJson(json);

  final bool received;

  Map<String, Object?> toJson() => _$Data529ToJson(this);
}
