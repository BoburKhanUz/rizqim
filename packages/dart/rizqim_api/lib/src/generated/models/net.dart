// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'net.g.dart';

@JsonSerializable()
class Net {
  const Net({
    required this.opening,
    required this.closing,
    required this.change,
  });

  factory Net.fromJson(Map<String, Object?> json) => _$NetFromJson(json);

  final String opening;
  final String closing;
  final String change;

  Map<String, Object?> toJson() => _$NetToJson(this);
}
