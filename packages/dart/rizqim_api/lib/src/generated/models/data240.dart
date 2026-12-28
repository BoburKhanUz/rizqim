// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'unsigned_tills.dart';

part 'data240.g.dart';

@JsonSerializable()
class Data240 {
  const Data240({
    required this.enforce,
    required this.signingTills,
    required this.unsignedTills,
  });

  factory Data240.fromJson(Map<String, Object?> json) =>
      _$Data240FromJson(json);

  final bool enforce;
  @JsonKey(name: 'signing_tills')
  final int signingTills;
  @JsonKey(name: 'unsigned_tills')
  final List<UnsignedTills> unsignedTills;

  Map<String, Object?> toJson() => _$Data240ToJson(this);
}
