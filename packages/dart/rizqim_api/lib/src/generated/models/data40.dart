// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'ingest_shift.dart';

part 'data40.g.dart';

@JsonSerializable()
class Data40 {
  const Data40({
    required this.accepted,
    required this.uploadS,
    required this.sampleS,
    required this.rev,
    required this.shift,
  });

  factory Data40.fromJson(Map<String, Object?> json) => _$Data40FromJson(json);

  final int accepted;
  @JsonKey(name: 'upload_s')
  final int uploadS;
  @JsonKey(name: 'sample_s')
  final int sampleS;
  final String? rev;
  final IngestShift shift;

  Map<String, Object?> toJson() => _$Data40ToJson(this);
}
