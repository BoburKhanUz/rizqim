// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data377.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data377 _$Data377FromJson(Map<String, dynamic> json) => Data377(
  id: (json['id'] as num).toInt(),
  status: MenuImportStatus.fromJson(json['status'] as String),
  branchId: (json['branch_id'] as num).toInt(),
  createdAt: json['created_at'] as String,
  seesMoney: json['sees_money'] as bool,
  photos: (json['photos'] as List<dynamic>)
      .map((e) => Photos11.fromJson(e as Map<String, dynamic>))
      .toList(),
  paper: Paper6.fromJson(json['paper'] as Map<String, dynamic>),
  total: json['total'] as String,
  sameAs: json['same_as'] == null
      ? null
      : SameAs5.fromJson(json['same_as'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines36.fromJson(e as Map<String, dynamic>))
      .toList(),
  linesMax: (json['lines_max'] as num).toInt(),
  linesCut: (json['lines_cut'] as num).toInt(),
  result: json['result'] == null
      ? null
      : Result11.fromJson(json['result'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data377ToJson(Data377 instance) => <String, dynamic>{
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
