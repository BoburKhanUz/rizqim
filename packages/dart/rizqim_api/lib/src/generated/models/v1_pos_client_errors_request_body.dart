// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'reports2.dart';

part 'v1_pos_client_errors_request_body.g.dart';

@JsonSerializable()
class V1PosClientErrorsRequestBody {
  const V1PosClientErrorsRequestBody({required this.reports});

  factory V1PosClientErrorsRequestBody.fromJson(Map<String, Object?> json) =>
      _$V1PosClientErrorsRequestBodyFromJson(json);

  /// 1-10 reports: {app, type?, message?, stack?, release?, platform?, path?, context?}.
  final List<Reports2> reports;

  Map<String, Object?> toJson() => _$V1PosClientErrorsRequestBodyToJson(this);
}
