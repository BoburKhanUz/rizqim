// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data375.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data375 _$Data375FromJson(Map<String, dynamic> json) => Data375(
  id: (json['id'] as num).toInt(),
  status: MenuImportStatus.fromJson(json['status'] as String),
  branchId: (json['branch_id'] as num).toInt(),
  createdAt: json['created_at'] as String,
  seesMoney: json['sees_money'] as bool,
  photos: (json['photos'] as List<dynamic>)
      .map((e) => Photos10.fromJson(e as Map<String, dynamic>))
      .toList(),
  paper: Paper4.fromJson(json['paper'] as Map<String, dynamic>),
  total: json['total'] as String,
  sameAs: json['same_as'] == null
      ? null
      : SameAs4.fromJson(json['same_as'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines34.fromJson(e as Map<String, dynamic>))
      .toList(),
  linesMax: (json['lines_max'] as num).toInt(),
  linesCut: (json['lines_cut'] as num).toInt(),
  result: json['result'] == null
      ? null
      : Result10.fromJson(json['result'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data375ToJson(Data375 instance) => <String, dynamic>{
  'id': instance.id,
  'status': instance.status,
  'branch_id': instance.branchId,
  'created_at': instance.createdAt,
  'sees_money': instance.seesMoney,
  'photos': instance.photos,
  'paper': instance.paper,
  'total': instance.total,
  'same_as': instance.sameAs,
  'lines': instance.lines,
  'lines_max': instance.linesMax,
  'lines_cut': instance.linesCut,
  'result': instance.result,
};
