// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'receipt3.dart';

part 'data385.g.dart';

@JsonSerializable()
class Data385 {
  const Data385({required this.already, required this.receipt});

  factory Data385.fromJson(Map<String, Object?> json) =>
      _$Data385FromJson(json);

  final bool already;
  final Receipt3 receipt;

  Map<String, Object?> toJson() => _$Data385ToJson(this);
}
