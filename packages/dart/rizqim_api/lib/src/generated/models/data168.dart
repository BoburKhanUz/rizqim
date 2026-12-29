// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'card.dart';

part 'data168.g.dart';

@JsonSerializable()
class Data168 {
  const Data168({required this.available, required this.card});

  factory Data168.fromJson(Map<String, Object?> json) =>
      _$Data168FromJson(json);

  final bool available;
  final Card? card;

  Map<String, Object?> toJson() => _$Data168ToJson(this);
}
