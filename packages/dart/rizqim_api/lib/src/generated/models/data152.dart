// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'card.dart';

part 'data152.g.dart';

@JsonSerializable()
class Data152 {
  const Data152({required this.available, required this.card});

  factory Data152.fromJson(Map<String, Object?> json) =>
      _$Data152FromJson(json);

  final bool available;
  final Card? card;

  Map<String, Object?> toJson() => _$Data152ToJson(this);
}
