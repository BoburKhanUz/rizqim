// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'vat.dart';
import 'mxik.dart';

part 'last_check.g.dart';

@JsonSerializable()
class LastCheck {
  const LastCheck({
    required this.checkedAt,
    required this.vat,
    required this.mxik,
  });

  factory LastCheck.fromJson(Map<String, Object?> json) =>
      _$LastCheckFromJson(json);

  @JsonKey(name: 'checked_at')
  final String checkedAt;
  final Vat vat;
  final Mxik mxik;

  Map<String, Object?> toJson() => _$LastCheckToJson(this);
}
