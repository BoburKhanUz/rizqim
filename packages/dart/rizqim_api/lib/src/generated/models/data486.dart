// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'requests2.dart';
import 'missed.dart';

part 'data486.g.dart';

@JsonSerializable()
class Data486 {
  const Data486({required this.requests, required this.missed});

  factory Data486.fromJson(Map<String, Object?> json) =>
      _$Data486FromJson(json);

  final List<Requests2> requests;
  final List<Missed> missed;

  Map<String, Object?> toJson() => _$Data486ToJson(this);
}
