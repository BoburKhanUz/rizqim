// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'copied.dart';
import 'skipped.dart';

part 'data116.g.dart';

@JsonSerializable()
class Data116 {
  const Data116({required this.copied, required this.skipped});

  factory Data116.fromJson(Map<String, Object?> json) =>
      _$Data116FromJson(json);

  final List<Copied> copied;
  final List<Skipped> skipped;

  Map<String, Object?> toJson() => _$Data116ToJson(this);
}
