// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data85.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data85 _$Data85FromJson(Map<String, dynamic> json) => Data85(
  branchId: (json['branch_id'] as num).toInt(),
  from: json['from'] as String,
  to: json['to'] as String,
  batches: (json['batches'] as List<dynamic>)
      .map((e) => Batches2.fromJson(e as Map<String, dynamic>))
      .toList(),
  days: (json['days'] as List<dynamic>)
      .map((e) => Days2.fromJson(e as Map<String, dynamic>))
      .toList(),
  writeOffs: (json['write_offs'] as List<dynamic>)
      .map((e) => WriteOffs2.fromJson(e as Map<String, dynamic>))
      .toList(),
  inSets: json['in_sets'] as List<dynamic>,
);

Map<String, dynamic> _$Data85ToJson(Data85 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'from': instance.from,
  'to': instance.to,
  'batches': instance.batches,
  'days': instance.days,
  'write_offs': instance.writeOffs,
  'in_sets': instance.inSets,
};
