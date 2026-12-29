// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'requests2.dart';
import 'missed.dart';

part 'data435.g.dart';

@JsonSerializable()
class Data435 {
  const Data435({required this.requests, required this.missed});

  factory Data435.fromJson(Map<String, Object?> json) =>
      _$Data435FromJson(json);

  final List<Requests2> requests;
  final List<Missed> missed;

  Map<String, Object?> toJson() => _$Data435ToJson(this);
}
