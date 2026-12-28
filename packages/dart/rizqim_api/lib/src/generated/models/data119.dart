// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'copied.dart';
import 'skipped.dart';

part 'data119.g.dart';

@JsonSerializable()
class Data119 {
  const Data119({required this.copied, required this.skipped});

  factory Data119.fromJson(Map<String, Object?> json) =>
      _$Data119FromJson(json);

  final List<Copied> copied;
  final List<Skipped> skipped;

  Map<String, Object?> toJson() => _$Data119ToJson(this);
}
